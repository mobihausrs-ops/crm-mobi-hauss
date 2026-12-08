<?php
// Cliente da Meta Graph API: Marketing API (Etapa 5, só leitura: GET) e API de Conversões (Etapa 6: post()).
// Etapa 6: post() envia JSON para outro "perfil" de credencial ($op['cred']: token, base, versão e rótulo) sem tocar
// na configuração dos anúncios; POST nunca é repetido dentro da mesma chamada (a fila da Etapa 6 decide a nova tentativa)
// e não mexe no uso guardado dos anúncios ($op['uso'] = false).
// - Paginação por paging.next (só na mesma origem configurada e com caminho /vNN.N/; o access_token da URL é retirado
//   e o token vai no cabeçalho).
// - Prazo total por execução (definirPrazo): conferido antes de cada chamada e de cada página; o timeout de cada
//   chamada nunca passa do tempo que sobra. Chamada que esgotou o tempo não é repetida. Com $op['timeout_inteiro']
//   (POST da Conversões), a chamada nem começa se o tempo que sobra for menor que o timeout (erro "prazo").
// - Nova tentativa só em falha de conexão rápida (não conectou) e em 5xx/código 1 ou 2. Limite de uso: não repete;
//   devolve o erro com o tempo de espera informado pela Meta e o MetaSync pausa as leituras.
// - Erros classificados (token, permissão, limite...) com mensagem em português; o token nunca vai para log, tela ou exceção.
// - Lê os cabeçalhos de uso (X-Business-Use-Case-Usage, X-FB-Ads-Insights-Throttle, X-Ad-Account-Usage).
// Fontes: pesquisa_meta_marketing.md (08/12/2026), seções 5 e 7; Graph API "Rate Limits" (estimated_time_to_regain_access
// em minutos; reset_time_duration em segundos), conferida em 08/12/2026.
declare(strict_types=1);

final class MetaGraph
{
    public const TIMEOUT_PADRAO = 60;    // insights podem demorar
    public const TIMEOUT_CURTO = 10;     // GET /{id} (atribuição)
    private const TIMEOUT_CONEXAO = 10;
    private const TENTATIVAS = 3;        // 1 + 2 novas tentativas (só conexão rápida e 5xx)
    private const ESPERA_BASE = 2;       // segundos: 2, 4
    private const FALHA_RAPIDA = 5.0;    // falha de conexão abaixo disso (s) conta como "rápida" e pode repetir
    private const MINIMO_PARA_CHAMAR = 5; // com menos que isso de prazo, não começa outra chamada

    /** Códigos de limite de uso (Graph API e Marketing API). */
    private const LIMITE = [4, 17, 32, 341, 613, 80000, 80001, 80002, 80003, 80004, 80005, 80006, 80008, 80009, 80014];

    /** Último uso informado pela Meta (maior porcentagem e minutos para recuperar). */
    private static ?array $uso = null;
    /** Contador de chamadas HTTP feitas neste processo (testes e resumo). */
    public static int $chamadas = 0;
    /** Função de espera (troca em teste). */
    public static $dormir = null;
    /** Fim do prazo desta execução (microtime) ou null sem prazo. */
    private static ?float $prazoFim = null;

    /** Define o prazo total desta execução (segundos a partir de agora). */
    public static function definirPrazo(int $segundos): void
    {
        self::$prazoFim = microtime(true) + max(1, $segundos);
    }

    public static function semPrazo(): void
    {
        self::$prazoFim = null;
    }

    /** Segundos que restam do prazo (PHP_INT_MAX sem prazo). */
    public static function restante(): int
    {
        return self::$prazoFim === null ? PHP_INT_MAX : (int) floor(self::$prazoFim - microtime(true));
    }

    /** GET de um caminho (ex.: "/act_1/campaigns"). $op: timeout (s) e tentativas (1 = sem nova tentativa). */
    public static function get(string $caminho, array $query = [], array $op = []): array
    {
        return self::requisitar(self::montarUrl($caminho, $query, $op['cred'] ?? null), $op);
    }

    /**
     * POST com corpo JSON (Etapa 6, API de Conversões). $op['cred'] = ['token', 'base', 'versao', 'rotulo'];
     * sem 'cred' usa a configuração dos anúncios. Nunca repete (tentativas = 1): um POST que talvez tenha chegado
     * não é reenviado aqui. O token vai no cabeçalho Authorization e, se $op['token_no_corpo'], também no corpo
     * (campo access_token, como na documentação); nunca na URL.
     */
    public static function post(string $caminho, array $corpo, array $op = []): array
    {
        $op['tentativas'] = 1;
        $op['metodo'] = 'POST';
        $op['corpo'] = $corpo;
        return self::requisitar(self::montarUrl($caminho, [], $op['cred'] ?? null), $op);
    }

    /**
     * GET seguindo paging.next até o fim. Devolve a lista "data" completa.
     * $maxPaginas evita laço infinito (cursor repetido). O prazo é conferido antes de cada página.
     */
    public static function todos(string $caminho, array $query = [], int $maxPaginas = 500, array $op = []): array
    {
        $itens = [];
        $url = self::montarUrl($caminho, $query, $op['cred'] ?? null);
        $vistas = [];
        for ($p = 0; $p < $maxPaginas; $p++) {
            $r = self::requisitar($url, $op);
            foreach ((array) ($r['data'] ?? []) as $item) {
                if (is_array($item)) {
                    $itens[] = $item;
                }
            }
            $next = $r['paging']['next'] ?? null;
            if (!is_string($next) || $next === '') {
                return $itens;
            }
            $url = self::urlSegura($next, $op['cred']['base'] ?? null);
            if (isset($vistas[$url])) {
                throw new MetaGraphErro('outro', 'A Meta repetiu a mesma página de resultados; a leitura foi interrompida.');
            }
            $vistas[$url] = true;
        }
        throw new MetaGraphErro('outro', 'Resultado com páginas demais; a leitura foi interrompida.');
    }

    /** Resumo do último uso (para Configurações): ['pct' => int, 'minutos' => int, 'tipo' => string]. */
    public static function uso(): ?array
    {
        return self::$uso;
    }

    public static function zerarUso(): void
    {
        self::$uso = null;
    }

    private static function montarUrl(string $caminho, array $query, ?array $cred = null): string
    {
        if (!preg_match('#^/[A-Za-z0-9_./-]{1,200}$#', $caminho) || str_contains($caminho, '..')) {
            throw new MetaGraphErro('config', 'Caminho inválido para a Meta.');
        }
        if ($cred !== null) {
            $base = rtrim((string) ($cred['base'] ?? ''), '/');
            $versao = (string) ($cred['versao'] ?? '');
            $erroBase = MetaAdsConfig::erroBase($base, (string) ($cred['chave_base'] ?? 'graph_base'));
            if ($erroBase === null && !preg_match('/^v\d{1,3}\.\d{1,2}$/', $versao)) {
                $erroBase = 'Versão da Graph API inválida (use o formato v27.0).';
            }
        } else {
            $base = MetaAdsConfig::graphBase();
            $versao = MetaAdsConfig::versao();
            $erroBase = MetaAdsConfig::erroGraphBase();
        }
        if ($erroBase !== null) {
            throw new MetaGraphErro('config', $erroBase);
        }
        $url = $base . '/' . $versao . $caminho;
        foreach ($query as $k => $v) {
            if (is_array($v)) {
                $query[$k] = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        unset($query['access_token']);
        return $query ? $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : $url;
    }

    /**
     * paging.next: só da mesma origem configurada (esquema, host e porta), sem usuário/senha e com caminho
     * começando por /vNN.N/; retira access_token (o token vai no cabeçalho).
     */
    public static function urlSegura(string $next, ?string $base = null): string
    {
        $a = parse_url($next);
        $b = parse_url($base ?? MetaAdsConfig::graphBase());
        if (!is_array($a) || !is_array($b) || !isset($a['scheme'], $a['host'], $b['scheme'], $b['host']) || isset($a['user']) || isset($a['pass'])
            || strtolower($a['scheme']) !== strtolower($b['scheme']) || strtolower($a['host']) !== strtolower($b['host'])
            || (int) ($a['port'] ?? 0) !== (int) ($b['port'] ?? 0)) {
            Log::aviso('Meta Ads: endereço de paginação recusado (outra origem)');
            throw new MetaGraphErro('outro', 'Endereço de paginação recusado.');
        }
        $caminho = (string) ($a['path'] ?? '');
        if (!preg_match('#^/v\d{1,3}\.\d{1,2}/[A-Za-z0-9_./-]{1,200}$#', $caminho) || str_contains($caminho, '..')) {
            Log::aviso('Meta Ads: endereço de paginação recusado (caminho sem versão)');
            throw new MetaGraphErro('outro', 'Endereço de paginação recusado.');
        }
        parse_str((string) ($a['query'] ?? ''), $q);
        unset($q['access_token']);
        $porta = isset($a['port']) ? ':' . (int) $a['port'] : '';
        return $a['scheme'] . '://' . $a['host'] . $porta . $caminho . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
    }

    private static function requisitar(string $url, array $op = []): array
    {
        $cred = $op['cred'] ?? null;
        $token = $cred !== null ? trim((string) ($cred['token'] ?? '')) : MetaAdsConfig::token();
        if ($token === '') {
            throw new MetaGraphErro('config', $cred !== null
                ? 'Token não configurado em app/config.php.'
                : 'Token da Meta Marketing API não configurado em app/config.php (meta_ads.token).');
        }
        $timeout = max(1, (int) ($op['timeout'] ?? self::TIMEOUT_PADRAO));
        $tentativas = max(1, min(self::TENTATIVAS, (int) ($op['tentativas'] ?? self::TENTATIVAS)));
        for ($t = 1; ; $t++) {
            $resta = self::restante();
            // timeout_inteiro (POST da Conversões): só começa com o timeout inteiro disponível, nunca encurtado
            if ($resta < self::MINIMO_PARA_CHAMAR || (!empty($op['timeout_inteiro']) && $resta < $timeout)) {
                throw new MetaGraphErro('prazo', 'Tempo desta sincronização esgotado; o restante fica para a próxima execução.');
            }
            $inicio = microtime(true);
            try {
                return self::executar($url, $token, min($timeout, $resta), $op);
            } catch (MetaGraphErro $e) {
                // Repete só: falha de conexão rápida (não conectou; nunca tempo esgotado) e instabilidade (5xx, código 1/2).
                // Limite de uso não repete: o MetaSync pausa pelo tempo informado pela Meta.
                $rapida = $e->tipo === 'conexao' && !$e->tempoEsgotado && (microtime(true) - $inicio) < self::FALHA_RAPIDA;
                $repetir = ($rapida || $e->tipo === 'temporario') && $t < $tentativas;
                $espera = self::ESPERA_BASE ** $t;
                if (!$repetir || self::restante() < $espera + self::MINIMO_PARA_CHAMAR) {
                    throw $e;
                }
                self::dormir($espera);
            }
        }
    }

    private static function dormir(int $seg): void
    {
        if (is_callable(self::$dormir)) {
            (self::$dormir)($seg);
            return;
        }
        sleep($seg);
    }

    private static function executar(string $url, string $token, int $timeout, array $op = []): array
    {
        $cabecalhos = [];
        $rotulo = (string) ($op['cred']['rotulo'] ?? 'Meta Ads');
        $post = ($op['metodo'] ?? 'GET') === 'POST';
        $http = ['Authorization: Bearer ' . $token, 'Accept: application/json', 'User-Agent: CRM'];
        $ch = curl_init($url);
        if ($post) {
            $corpo = (array) ($op['corpo'] ?? []);
            if (!empty($op['token_no_corpo'])) {
                $corpo['access_token'] = $token;
            }
            $json = json_encode($corpo, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            if ($json === false) {
                throw new MetaGraphErro('parametro', 'Não foi possível montar o corpo da chamada.');
            }
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            $http[] = 'Content-Type: application/json';
        } else {
            curl_setopt($ch, CURLOPT_HTTPGET, true);
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(self::TIMEOUT_CONEXAO, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
            CURLOPT_HTTPHEADER => $http,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $linha) use (&$cabecalhos): int {
                $p = strpos($linha, ':');
                if ($p !== false) {
                    $cabecalhos[strtolower(trim(substr($linha, 0, $p)))] = trim(substr($linha, $p + 1));
                }
                return strlen($linha);
            },
        ]);
        self::$chamadas++;
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errno = curl_errno($ch);
        $erroCurl = curl_error($ch);
        curl_close($ch);
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if ($corpo === false) {
            $esgotou = $errno === CURLE_OPERATION_TIMEDOUT;
            Log::aviso($rotulo . ' sem resposta', ['caminho' => self::caminhoLog($caminho), 'erro' => self::limpar($erroCurl, $token), 'timeout' => $timeout]);
            $e = new MetaGraphErro('conexao', $esgotou
                ? 'A Meta demorou demais para responder (mais de ' . $timeout . ' s). O CRM tenta de novo mais tarde.'
                : 'Sem conexão com a Meta (rede). Tente de novo.');
            $e->tempoEsgotado = $esgotou;
            throw $e;
        }
        $espera = ($op['uso'] ?? true) === false ? self::esperaLimite($cabecalhos) : self::lerUso($cabecalhos);
        $dados = json_decode((string) $corpo, true);
        if ($status >= 200 && $status < 300 && is_array($dados) && !isset($dados['error'])) {
            return $dados;
        }
        $e = is_array($dados['error'] ?? null) ? $dados['error'] : [];
        $codigo = (int) ($e['code'] ?? 0);
        $sub = (int) ($e['error_subcode'] ?? 0);
        $original = self::limpar((string) ($e['message'] ?? ''), $token);
        Log::aviso($rotulo . ' recusou', ['status' => $status, 'codigo' => $codigo, 'subcodigo' => $sub, 'caminho' => self::caminhoLog($caminho)]);
        [$tipo, $msg] = self::classificar($status, $codigo, $sub);
        if ($tipo === 'outro' || $tipo === 'parametro') {
            $msg .= $original !== '' ? ': ' . mb_substr($original, 0, 200) : '';
        }
        $msg .= $codigo ? ' [código ' . $codigo . ($sub ? '/' . $sub : '') . ']' : ($status ? ' [HTTP ' . $status . ']' : '');
        $erro = new MetaGraphErro($tipo, $msg, $codigo, $sub, $status, $tipo === 'limite' ? max($espera, 0) : 0);
        $erro->metaMensagem = mb_substr(self::limpar(trim((string) ($e['error_user_msg'] ?? '') !== '' ? $original . ' — ' . (string) $e['error_user_msg'] : $original), $token), 0, 500);
        $erro->fbtrace = mb_substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($e['fbtrace_id'] ?? '')) ?? '', 0, 60);
        throw $erro;
    }

    /** Classificação dos erros (pesquisa, seção 7). */
    public static function classificar(int $status, int $codigo, int $sub): array
    {
        if ($codigo === 190 || $codigo === 102 || in_array($sub, [458, 459, 460, 463, 464, 467, 492], true)) {
            return ['token', 'Token da Meta expirado ou inválido. Gere um novo token do usuário do sistema e atualize meta_ads.token em app/config.php'];
        }
        if ($codigo === 10 || $codigo === 270 || ($codigo >= 200 && $codigo <= 299)) {
            return ['permissao', 'O token não tem permissão para ler esta conta de anúncios (ads_read e acesso do usuário do sistema à conta)'];
        }
        if (in_array($codigo, self::LIMITE, true)) {
            return ['limite', 'Limite de uso da Meta atingido. O CRM tenta de novo mais tarde'];
        }
        if ($codigo === 100 && $sub === 1487534) {
            return ['dados_demais', 'Período grande demais para uma chamada'];
        }
        if ($codigo === 100 || $codigo === 3018 || $codigo === 2635 || $codigo === 2642) {
            return ['parametro', 'A Meta recusou a consulta'];
        }
        if ($status >= 500 || $codigo === 1 || $codigo === 2) {
            return ['temporario', 'A Meta está instável no momento. O CRM tenta de novo'];
        }
        return ['outro', 'A Meta recusou a chamada'];
    }

    /**
     * Lê os cabeçalhos de uso e guarda o maior percentual. Devolve segundos sugeridos de espera: o maior entre
     * estimated_time_to_regain_access (X-Business-Use-Case-Usage, em minutos) e reset_time_duration
     * (X-Ad-Account-Usage, em segundos). Só é usado quando a resposta é erro de limite.
     */
    private static function lerUso(array $cab): int
    {
        $pct = 0;
        $min = 0;
        $tipo = '';
        $buc = json_decode((string) ($cab['x-business-use-case-usage'] ?? ''), true);
        if (is_array($buc)) {
            foreach ($buc as $lista) {
                foreach ((array) $lista as $u) {
                    if (!is_array($u)) {
                        continue;
                    }
                    $p = max((int) ($u['call_count'] ?? 0), (int) ($u['total_cputime'] ?? 0), (int) ($u['total_time'] ?? 0));
                    if ($p >= $pct) {
                        $pct = $p;
                        $tipo = (string) ($u['type'] ?? '');
                    }
                    $min = max($min, (int) ($u['estimated_time_to_regain_access'] ?? 0));
                }
            }
        }
        $reset = 0;
        foreach (['x-fb-ads-insights-throttle' => 'ads_insights', 'x-ad-account-usage' => 'conta'] as $h => $rot) {
            $j = json_decode((string) ($cab[$h] ?? ''), true);
            if (is_array($j)) {
                $p = max((int) ($j['app_id_util_pct'] ?? 0), (int) ($j['acc_id_util_pct'] ?? 0));
                if ($p > $pct) {
                    $pct = $p;
                    $tipo = $rot;
                }
                if ($h === 'x-ad-account-usage') {
                    $reset = max($reset, min(86400, (int) ($j['reset_time_duration'] ?? 0)));
                }
            }
        }
        $min = min($min, 1440);
        $seg = max($min * 60, $reset);
        if ($pct > 0 || $seg > 0 || self::$uso === null) {
            self::$uso = ['pct' => min($pct, 100), 'minutos' => (int) ceil($seg / 60), 'tipo' => mb_substr($tipo, 0, 30), 'em' => agora_utc()];
        }
        return $seg;
    }

    /** Caminho para o log: o ID do dataset (Etapa 6) não vai para o log. */
    private static function caminhoLog(string $caminho): string
    {
        return (string) preg_replace('#/\d{5,}/events$#', '/{dataset}/events', $caminho);
    }

    /** Só o tempo de espera de limite (sem mexer no uso guardado dos anúncios). */
    private static function esperaLimite(array $cab): int
    {
        $antes = self::$uso;
        $seg = self::lerUso($cab);
        self::$uso = $antes;
        return $seg;
    }

    /** Tira o token e qualquer access_token=... de um texto. */
    private static function limpar(string $s, string $token): string
    {
        if ($token !== '') {
            $s = str_replace($token, '***', $s);
        }
        return (string) preg_replace('/access_token=[^&\s"]+/i', 'access_token=***', $s);
    }
}

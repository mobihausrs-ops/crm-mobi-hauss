<?php
// Cliente da Meta Marketing API (Etapa 5, só leitura: GET).
// - Paginação por paging.next (só na mesma origem configurada; o access_token da URL é retirado e o token vai no cabeçalho).
// - Timeout, nova tentativa com espera exponencial em 5xx, falha de conexão e limite de uso.
// - Erros classificados (token, permissão, limite...) com mensagem em português; o token nunca vai para log, tela ou exceção.
// - Lê os cabeçalhos de uso (X-Business-Use-Case-Usage, X-FB-Ads-Insights-Throttle, X-Ad-Account-Usage).
// Fontes: pesquisa_meta_marketing.md (08/12/2026), seções 5 e 7.
declare(strict_types=1);

final class MetaGraph
{
    private const TIMEOUT = 60;          // insights podem demorar
    private const TENTATIVAS = 3;        // 1 + 2 novas tentativas
    private const ESPERA_BASE = 2;       // segundos: 2, 4
    private const ESPERA_MAX_LIMITE = 60; // acima disso (estimated_time_to_regain_access), não espera: pausa e devolve

    /** Códigos de limite de uso (Graph API e Marketing API). */
    private const LIMITE = [4, 17, 32, 341, 613, 80000, 80001, 80002, 80003, 80004, 80005, 80006, 80008, 80009, 80014];

    /** Último uso informado pela Meta (maior porcentagem e minutos para recuperar). */
    private static ?array $uso = null;
    /** Contador de chamadas HTTP feitas neste processo (testes e resumo). */
    public static int $chamadas = 0;
    /** Função de espera (troca em teste). */
    public static $dormir = null;

    /** GET de um caminho (ex.: "/act_1/campaigns"). Devolve o JSON decodificado. */
    public static function get(string $caminho, array $query = []): array
    {
        return self::requisitar(self::montarUrl($caminho, $query));
    }

    /**
     * GET seguindo paging.next até o fim. Devolve a lista "data" completa.
     * $maxPaginas evita laço infinito (cursor repetido).
     */
    public static function todos(string $caminho, array $query = [], int $maxPaginas = 500): array
    {
        $itens = [];
        $url = self::montarUrl($caminho, $query);
        $vistas = [];
        for ($p = 0; $p < $maxPaginas; $p++) {
            $r = self::requisitar($url);
            foreach ((array) ($r['data'] ?? []) as $item) {
                if (is_array($item)) {
                    $itens[] = $item;
                }
            }
            $next = $r['paging']['next'] ?? null;
            if (!is_string($next) || $next === '') {
                return $itens;
            }
            $url = self::urlSegura($next);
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

    private static function montarUrl(string $caminho, array $query): string
    {
        if (!preg_match('#^/[A-Za-z0-9_./-]{1,200}$#', $caminho) || str_contains($caminho, '..')) {
            throw new MetaGraphErro('config', 'Caminho inválido para a Meta.');
        }
        $url = MetaAdsConfig::graphBase() . '/' . MetaAdsConfig::versao() . $caminho;
        foreach ($query as $k => $v) {
            if (is_array($v)) {
                $query[$k] = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        unset($query['access_token']);
        return $query ? $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : $url;
    }

    /** paging.next: só da mesma origem configurada; retira access_token (o token vai no cabeçalho). */
    private static function urlSegura(string $next): string
    {
        $a = parse_url($next);
        $b = parse_url(MetaAdsConfig::graphBase());
        if (!is_array($a) || !isset($a['scheme'], $a['host'], $b['scheme'], $b['host']) || isset($a['user']) || isset($a['pass'])
            || strtolower($a['scheme']) !== strtolower($b['scheme']) || strtolower($a['host']) !== strtolower($b['host'])
            || (int) ($a['port'] ?? 0) !== (int) ($b['port'] ?? 0)) {
            Log::aviso('Meta Ads: endereço de paginação recusado (outra origem)');
            throw new MetaGraphErro('outro', 'Endereço de paginação recusado.');
        }
        parse_str((string) ($a['query'] ?? ''), $q);
        unset($q['access_token']);
        $porta = isset($a['port']) ? ':' . (int) $a['port'] : '';
        return $a['scheme'] . '://' . $a['host'] . $porta . ($a['path'] ?? '') . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
    }

    private static function requisitar(string $url): array
    {
        $token = MetaAdsConfig::token();
        if ($token === '') {
            throw new MetaGraphErro('config', 'Token da Meta Marketing API não configurado em app/config.php (meta_ads.token).');
        }
        $ultimo = null;
        for ($t = 1; $t <= self::TENTATIVAS; $t++) {
            try {
                return self::executar($url, $token);
            } catch (MetaGraphErro $e) {
                $ultimo = $e;
                $repetir = in_array($e->tipo, ['temporario', 'conexao', 'limite'], true) && $t < self::TENTATIVAS;
                if (!$repetir || ($e->tipo === 'limite' && $e->esperarSeg > self::ESPERA_MAX_LIMITE)) {
                    break;
                }
                $espera = max(self::ESPERA_BASE ** $t, $e->tipo === 'limite' ? $e->esperarSeg : 0);
                self::dormir(min($espera, self::ESPERA_MAX_LIMITE));
            }
        }
        throw $ultimo;
    }

    private static function dormir(int $seg): void
    {
        if (is_callable(self::$dormir)) {
            (self::$dormir)($seg);
            return;
        }
        sleep($seg);
    }

    private static function executar(string $url, string $token): array
    {
        $cabecalhos = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json', 'User-Agent: CRM'],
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
        $erroCurl = curl_error($ch);
        curl_close($ch);
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        if ($corpo === false) {
            Log::aviso('Meta Ads sem resposta', ['caminho' => $caminho, 'erro' => self::limpar($erroCurl, $token)]);
            throw new MetaGraphErro('conexao', 'Sem conexão com a Meta (tempo esgotado ou rede). Tente de novo.');
        }
        $espera = self::lerUso($cabecalhos);
        $dados = json_decode((string) $corpo, true);
        if ($status >= 200 && $status < 300 && is_array($dados) && !isset($dados['error'])) {
            return $dados;
        }
        $e = is_array($dados['error'] ?? null) ? $dados['error'] : [];
        $codigo = (int) ($e['code'] ?? 0);
        $sub = (int) ($e['error_subcode'] ?? 0);
        $original = self::limpar((string) ($e['message'] ?? ''), $token);
        Log::aviso('Meta Ads recusou', ['status' => $status, 'codigo' => $codigo, 'subcodigo' => $sub, 'caminho' => $caminho]);
        [$tipo, $msg] = self::classificar($status, $codigo, $sub);
        if ($tipo === 'outro' || $tipo === 'parametro') {
            $msg .= $original !== '' ? ': ' . mb_substr($original, 0, 200) : '';
        }
        $msg .= $codigo ? ' [código ' . $codigo . ($sub ? '/' . $sub : '') . ']' : ($status ? ' [HTTP ' . $status . ']' : '');
        throw new MetaGraphErro($tipo, $msg, $codigo, $sub, $status, $tipo === 'limite' ? max($espera, 0) : 0);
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
     * Lê os cabeçalhos de uso e guarda o maior percentual. Devolve segundos sugeridos de espera
     * (estimated_time_to_regain_access, em minutos na documentação).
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
        foreach (['x-fb-ads-insights-throttle' => 'ads_insights', 'x-ad-account-usage' => 'conta'] as $h => $rot) {
            $j = json_decode((string) ($cab[$h] ?? ''), true);
            if (is_array($j)) {
                $p = max((int) ($j['app_id_util_pct'] ?? 0), (int) ($j['acc_id_util_pct'] ?? 0));
                if ($p > $pct) {
                    $pct = $p;
                    $tipo = $rot;
                }
            }
        }
        if ($pct > 0 || $min > 0 || self::$uso === null) {
            self::$uso = ['pct' => min($pct, 100), 'minutos' => $min, 'tipo' => mb_substr($tipo, 0, 30), 'em' => agora_utc()];
        }
        return $min * 60;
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

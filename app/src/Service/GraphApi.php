<?php
// Cliente HTTP da Graph API (WhatsApp Cloud API) com curl.
// A URL base vem de whatsapp.graph_base (app/config.php): em teste aponta para um servidor falso local.
// O token nunca é gravado em log nem devolvido para a tela.
declare(strict_types=1);

final class GraphApi
{
    private const TIMEOUT = 20;
    /** Hosts da Meta que servem mídia (o token só vai para eles). */
    public const HOSTS_MIDIA = ['fbsbx.com', 'whatsapp.net', 'facebook.com', 'fbcdn.net'];

    /**
     * Chamada à Graph API. $caminho começa com "/" e vem sem a versão (ex.: "/123/messages").
     * Devolve ['ok' => bool, 'status' => int, 'dados' => array, 'erro' => ?['codigo' => int, 'mensagem' => string]].
     */
    public static function chamar(string $metodo, string $caminho, array $query = [], ?array $json = null, ?array $multipart = null): array
    {
        $token = WhatsappConfig::token();
        if ($token === '') {
            return self::falha(0, 0, 'Token do WhatsApp não configurado em app/config.php.');
        }
        $erroBase = WhatsappConfig::erroGraphBase();
        if ($erroBase !== null) {
            return self::falha(0, 0, $erroBase);
        }
        if (!preg_match('#^/[A-Za-z0-9_./-]{1,200}$#', $caminho) || str_contains($caminho, '..')) {
            return self::falha(0, 0, 'Caminho inválido para a Graph API.');
        }
        $url = WhatsappConfig::graphBase() . '/' . WhatsappConfig::versao() . $caminho;
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        return self::executar($metodo, $url, $token, $json, $multipart);
    }

    /**
     * Mesma chamada de chamar(), com outro token (o token do negócio devolvido pelo cadastro da Coexistência).
     * O token fica só na memória desta requisição: nunca vai para banco, log ou tela.
     */
    public static function chamarComToken(string $token, string $metodo, string $caminho, array $query = [], ?array $json = null): array
    {
        if ($token === '') {
            return self::falha(0, 0, 'Token do negócio ausente.');
        }
        $erroBase = WhatsappConfig::erroGraphBase();
        if ($erroBase !== null) {
            return self::falha(0, 0, $erroBase);
        }
        if (!preg_match('#^/[A-Za-z0-9_./-]{1,200}$#', $caminho) || str_contains($caminho, '..')) {
            return self::falha(0, 0, 'Caminho inválido para a Graph API.');
        }
        $url = WhatsappConfig::graphBase() . '/' . WhatsappConfig::versao() . $caminho;
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        return self::executar($metodo, $url, $token, $json, null);
    }

    /**
     * Troca o código do cadastro (Embedded Signup, vale 5 min) pelo token do negócio.
     * Devolve ['ok' => true, 'token' => string] ou ['ok' => false, 'erro' => string]. Nada disso é gravado.
     */
    public static function trocarCodigo(string $codigo): array
    {
        $appId = WhatsappConfig::appId();
        $secret = WhatsappConfig::appSecret();
        if ($appId === '' || $secret === '') {
            return ['ok' => false, 'erro' => 'Preencha o App ID (aqui) e a chave secreta do app (app/config.php).'];
        }
        $erroBase = WhatsappConfig::erroGraphBase();
        if ($erroBase !== null) {
            return ['ok' => false, 'erro' => $erroBase];
        }
        $url = WhatsappConfig::graphBase() . '/' . WhatsappConfig::versao() . '/oauth/access_token?'
            . http_build_query(['client_id' => $appId, 'client_secret' => $secret, 'code' => $codigo], '', '&', PHP_QUERY_RFC3986);
        $r = self::executar('GET', $url, '', null, null);
        $token = $r['ok'] && is_string($r['dados']['access_token'] ?? null) ? $r['dados']['access_token'] : '';
        if ($token === '') {
            return ['ok' => false, 'erro' => $r['ok'] ? 'A Meta não devolveu o token.' : $r['erro']['mensagem']];
        }
        return ['ok' => true, 'token' => $token];
    }

    /**
     * Contas do WhatsApp (WABA) que o token do negócio pode gerenciar, lidas de debug_token
     * (granular_scopes de whatsapp_business_management). Usa o token do app (app_id|app_secret), só nesta chamada.
     * @return list<string>
     */
    public static function contasDoToken(string $tokenNegocio): array
    {
        $appId = WhatsappConfig::appId();
        $secret = WhatsappConfig::appSecret();
        if ($appId === '' || $secret === '' || $tokenNegocio === '' || WhatsappConfig::erroGraphBase() !== null) {
            return [];
        }
        $url = WhatsappConfig::graphBase() . '/' . WhatsappConfig::versao() . '/debug_token?'
            . http_build_query(['input_token' => $tokenNegocio], '', '&', PHP_QUERY_RFC3986);
        $r = self::executar('GET', $url, $appId . '|' . $secret, null, null);
        $ids = [];
        foreach (is_array($r['dados']['data']['granular_scopes'] ?? null) ? $r['dados']['data']['granular_scopes'] : [] as $g) {
            if (is_array($g) && ($g['scope'] ?? '') === 'whatsapp_business_management' && is_array($g['target_ids'] ?? null)) {
                foreach ($g['target_ids'] as $id) {
                    if (is_scalar($id) && preg_match('/^\d{5,25}$/', (string) $id)) {
                        $ids[] = (string) $id;
                    }
                }
            }
        }
        return array_values(array_unique($ids));
    }

    /** Segue a paginação (paging.next) só quando o endereço é da própria Graph API configurada. */
    public static function chamarUrl(string $url): array
    {
        $token = WhatsappConfig::token();
        if ($token === '' || !self::mesmaOrigem($url)) {
            return self::falha(0, 0, 'Endereço de paginação recusado.');
        }
        return self::executar('GET', $url, $token, null, null);
    }

    /**
     * Baixa um arquivo de mídia (URL devolvida por GET /{media-id}) para $destino, com Authorization: Bearer.
     * Para ao passar de $maxBytes. Devolve ['ok' => bool, 'bytes' => int, 'erro' => ?string].
     */
    public static function baixar(string $url, string $destino, int $maxBytes): array
    {
        $token = WhatsappConfig::token();
        if ($token === '') {
            return ['ok' => false, 'bytes' => 0, 'erro' => 'Token não configurado.'];
        }
        $alvo = self::destinoMidia($url);
        if ($alvo === null) {
            Log::aviso('WhatsApp: endereço de mídia recusado (fora dos hosts da Meta)', ['host' => mb_substr((string) parse_url($url, PHP_URL_HOST), 0, 80)]);
            return ['ok' => false, 'bytes' => 0, 'erro' => 'Endereço de mídia recusado.', 'recusado' => true];
        }
        $fp = @fopen($destino, 'wb');
        if (!$fp) {
            return ['ok' => false, 'bytes' => 0, 'erro' => 'Não foi possível gravar o arquivo.'];
        }
        $bytes = 0;
        $excedeu = false;
        $ch = curl_init($url);
        if ($alvo['resolve'] !== null) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$alvo['resolve']]); // usa o IP já conferido (sem nova consulta de DNS)
        }
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'User-Agent: CRM'],
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
            CURLOPT_WRITEFUNCTION => static function ($ch, string $parte) use ($fp, &$bytes, &$excedeu, $maxBytes): int {
                $bytes += strlen($parte);
                if ($bytes > $maxBytes) {
                    $excedeu = true;
                    return 0; // interrompe
                }
                return (int) fwrite($fp, $parte);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $erroCurl = curl_error($ch);
        curl_close($ch);
        fclose($fp);
        if ($excedeu) {
            @unlink($destino);
            return ['ok' => false, 'bytes' => $bytes, 'erro' => 'Arquivo maior que o limite.'];
        }
        if ($ok === false || $status !== 200) {
            @unlink($destino);
            return ['ok' => false, 'bytes' => $bytes, 'erro' => $ok === false ? 'Falha de conexão: ' . $erroCurl : 'HTTP ' . $status];
        }
        return ['ok' => true, 'bytes' => $bytes, 'erro' => null];
    }

    private static function executar(string $metodo, string $url, string $token, ?array $json, ?array $multipart): array
    {
        $ch = curl_init($url);
        $cab = ['Accept: application/json', 'User-Agent: CRM'];
        if ($token !== '') {
            $cab[] = 'Authorization: Bearer ' . $token; // vazio só na troca do código (credenciais vão na própria chamada)
        }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_NOPROXY => '127.0.0.1,localhost',
            CURLOPT_CUSTOMREQUEST => strtoupper($metodo),
        ];
        if ($json !== null) {
            $cab[] = 'Content-Type: application/json';
            $opts[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif ($multipart !== null) {
            $opts[CURLOPT_POSTFIELDS] = $multipart; // CURLFile para o arquivo
        }
        $opts[CURLOPT_HTTPHEADER] = $cab;
        curl_setopt_array($ch, $opts);
        $corpo = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $erroCurl = curl_error($ch);
        curl_close($ch);
        if ($corpo === false) {
            Log::aviso('Graph API sem resposta', ['erro' => $erroCurl]);
            return self::falha(0, 0, 'Sem conexão com a Meta. Tente de novo.');
        }
        $dados = json_decode((string) $corpo, true);
        $dados = is_array($dados) ? $dados : [];
        if ($status >= 200 && $status < 300 && !isset($dados['error'])) {
            return ['ok' => true, 'status' => $status, 'dados' => $dados, 'erro' => null];
        }
        $e = is_array($dados['error'] ?? null) ? $dados['error'] : [];
        $codigo = (int) ($e['code'] ?? 0);
        $msg = (string) ($e['error_user_msg'] ?? $e['message'] ?? ('HTTP ' . $status));
        $detalhe = (string) ($e['error_data']['details'] ?? '');
        Log::aviso('Graph API recusou', ['status' => $status, 'codigo' => $codigo]);
        return self::falha($status, $codigo, self::traduzir($codigo, $msg . ($detalhe !== '' ? ' (' . $detalhe . ')' : '')));
    }

    /** Mensagens em português para os erros conhecidos (pesquisa: "Erros úteis"). */
    public static function traduzir(int $codigo, string $original = ''): string
    {
        $t = [
            131047 => 'A janela de 24 h está fechada: só modelo aprovado (template) ou resposta pelo celular.',
            131026 => 'Mensagem não entregue ao número.',
            131051 => 'Tipo de mensagem não suportado.',
            130429 => 'Limite de envio da Meta atingido. Tente de novo em instantes.',
            131056 => 'Muitas mensagens para o mesmo número em pouco tempo. Aguarde um pouco.',
            131049 => 'A Meta não entregou para preservar o engajamento do cliente.',
            131052 => 'Falha ao baixar a mídia.',
            131053 => 'Falha ao enviar a mídia.',
            132001 => 'Modelo (template) não existe ou não está aprovado neste idioma.',
            190 => 'Token do WhatsApp expirado ou inválido. Atualize em app/config.php.',
            4 => 'Limite de chamadas à Meta atingido. Tente mais tarde.',
            80007 => 'Limite de chamadas à Meta atingido. Tente mais tarde.',
        ];
        $base = $t[$codigo] ?? 'A Meta recusou a operação.';
        return $codigo ? $base . ' [código ' . $codigo . ']' . ($original !== '' && !isset($t[$codigo]) ? ': ' . mb_substr($original, 0, 180) : '') : ($original !== '' ? mb_substr($original, 0, 200) : $base);
    }

    private static function falha(int $status, int $codigo, string $msg): array
    {
        return ['ok' => false, 'status' => $status, 'dados' => [], 'erro' => ['codigo' => $codigo, 'mensagem' => $msg]];
    }

    /**
     * O token só é enviado para: (a) https em host da Meta (sufixos HOSTS_MIDIA, porta 443) cujo IP não seja
     * privado, reservado ou loopback; ou (b) a mesma origem do whatsapp.graph_base configurado (simulador local).
     * Devolve ['resolve' => "host:443:ip" ou null] ou null quando recusado.
     */
    public static function destinoMidia(string $url, ?callable $resolver = null): ?array
    {
        $p = parse_url($url);
        if (!is_array($p) || !isset($p['host'], $p['scheme']) || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        if (self::mesmaOrigem($url)) {
            return ['resolve' => null];
        }
        $host = strtolower(rtrim((string) $p['host'], '.'));
        if (strtolower((string) $p['scheme']) !== 'https' || (isset($p['port']) && (int) $p['port'] !== 443)) {
            return null;
        }
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return null; // a Meta entrega por nome, nunca por IP
        }
        $daMeta = false;
        foreach (self::HOSTS_MIDIA as $suf) {
            if ($host === $suf || str_ends_with($host, '.' . $suf)) {
                $daMeta = true;
                break;
            }
        }
        if (!$daMeta) {
            return null;
        }
        $ips = $resolver ? (array) $resolver($host) : (gethostbynamel($host) ?: []);
        if (!$ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }
        return ['resolve' => $host . ':443:' . $ips[0]];
    }

    private static function mesmaOrigem(string $url): bool
    {
        if (WhatsappConfig::erroGraphBase() !== null) {
            return false; // endereço base inválido: nunca é tratado como origem confiável
        }
        $a = parse_url($url);
        $b = parse_url(WhatsappConfig::graphBase());
        return isset($a['host'], $b['host'], $a['scheme'], $b['scheme'])
            && strtolower($a['host']) === strtolower($b['host'])
            && strtolower($a['scheme']) === strtolower($b['scheme'])
            && (int) ($a['port'] ?? 0) === (int) ($b['port'] ?? 0);
    }
}

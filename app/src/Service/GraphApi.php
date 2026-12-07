<?php
// Cliente HTTP da Graph API (WhatsApp Cloud API) com curl.
// A URL base vem de whatsapp.graph_base (app/config.php): em teste aponta para um servidor falso local.
// O token nunca é gravado em log nem devolvido para a tela.
declare(strict_types=1);

final class GraphApi
{
    private const TIMEOUT = 20;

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
        if (!preg_match('#^/[A-Za-z0-9_./-]{1,200}$#', $caminho) || str_contains($caminho, '..')) {
            return self::falha(0, 0, 'Caminho inválido para a Graph API.');
        }
        $url = WhatsappConfig::graphBase() . '/' . WhatsappConfig::versao() . $caminho;
        if ($query) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        return self::executar($metodo, $url, $token, $json, $multipart);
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
        $p = parse_url($url);
        $esquema = strtolower((string) ($p['scheme'] ?? ''));
        // Só HTTPS (ou o mesmo endereço da Graph configurada, usado no teste local com HTTP)
        if (!isset($p['host']) || ($esquema !== 'https' && !self::mesmaOrigem($url))) {
            return ['ok' => false, 'bytes' => 0, 'erro' => 'Endereço de mídia recusado.'];
        }
        $fp = @fopen($destino, 'wb');
        if (!$fp) {
            return ['ok' => false, 'bytes' => 0, 'erro' => 'Não foi possível gravar o arquivo.'];
        }
        $bytes = 0;
        $excedeu = false;
        $ch = curl_init($url);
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
        $cab = ['Authorization: Bearer ' . $token, 'Accept: application/json', 'User-Agent: CRM'];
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

    private static function mesmaOrigem(string $url): bool
    {
        $a = parse_url($url);
        $b = parse_url(WhatsappConfig::graphBase());
        return isset($a['host'], $b['host'], $a['scheme'], $b['scheme'])
            && strtolower($a['host']) === strtolower($b['host'])
            && strtolower($a['scheme']) === strtolower($b['scheme'])
            && (int) ($a['port'] ?? 0) === (int) ($b['port'] ?? 0);
    }
}

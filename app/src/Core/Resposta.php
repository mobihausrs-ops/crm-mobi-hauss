<?php
// Respostas e cabeçalhos de segurança.
declare(strict_types=1);

final class Resposta
{
    private static ?string $nonce = null;
    private static bool $facebookSdk = false;

    /** Libera no CSP desta resposta o SDK JavaScript da Meta (só na aba WhatsApp, para o cadastro da Coexistência). */
    public static function permitirFacebookSdk(): void
    {
        self::$facebookSdk = true;
    }

    /** Nonce do CSP para scripts desta resposta. */
    public static function nonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = base64_encode(random_bytes(16));
        }
        return self::$nonce;
    }

    // Pacotes carregados da CDN. ATENÇÃO: ao trocar a versão de uma biblioteca em partials/head.php, partials/scripts.php,
    // propostas/layout.php ou install.php, troque aqui também, senão o navegador bloqueia o arquivo novo.
    private const CDN_SCRIPTS = ['bootstrap@5.3.9', 'sortablejs@1.15.7', 'chart.js@4.6.3'];
    private const CDN_ESTILOS = ['bootstrap@5.3.9', 'bootstrap-icons@1.13.2'];
    private const CDN_FONTES = ['bootstrap-icons@1.13.2'];

    /** Fontes do CSP para os pacotes da CDN ("https://host/npm/pacote@versao/"); vazio se a CDN não tem host. */
    private static function fontesCdn(array $pacotes): string
    {
        $base = cdn_base();
        $partes = parse_url($base);
        // Só endereço simples (http/https, host válido, sem usuário, consulta ou fragmento) e sem caractere que
        // quebre o cabeçalho; fora disso nenhuma fonte de CDN é liberada (falha fechada: só 'self')
        if (!is_array($partes) || !isset($partes['scheme'], $partes['host']) || !in_array(strtolower($partes['scheme']), ['https', 'http'], true)
            || isset($partes['user']) || isset($partes['pass']) || isset($partes['query']) || isset($partes['fragment'])
            || !preg_match('/^[a-z0-9.-]+$/i', $partes['host']) || !preg_match('#^[A-Za-z0-9._~:/%@+-]+$#', $base)) {
            return '';
        }
        return implode(' ', array_map(static fn(string $p): string => $base . '/' . $p . '/', $pacotes));
    }

    /** Cabeçalhos enviados em toda página. */
    public static function cabecalhosSeguranca(): void
    {
        if (headers_sent()) {
            return;
        }
        // CDN das bibliotecas: libera só a pasta de cada pacote na versão usada (partials/head.php e
        // partials/scripts.php), não o host inteiro. Vazio quando servidas pelo próprio domínio.
        $script = self::fontesCdn(self::CDN_SCRIPTS);
        $estilo = self::fontesCdn(self::CDN_ESTILOS);
        $fonte = self::fontesCdn(self::CDN_FONTES);
        $fb = self::$facebookSdk;
        $csp = implode('; ', array_filter([
            "default-src 'self'",
            "script-src 'self' $script 'nonce-" . self::nonce() . "'" . ($fb ? ' https://connect.facebook.net' : ''),
            "style-src 'self' $estilo 'nonce-" . self::nonce() . "'",
            "font-src 'self' $fonte",
            "img-src 'self' data:" . ($fb ? ' https://*.facebook.com https://*.fbcdn.net' : ''),
            "connect-src 'self' https://viacep.com.br" . ($fb ? ' https://*.facebook.com https://connect.facebook.net' : ''),
            $fb ? 'frame-src https://*.facebook.com' : '',
            "frame-ancestors 'none'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]));
        header('Content-Security-Policy: ' . $csp);
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, private');
        if (cookie_seguro()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function json(array $dados, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

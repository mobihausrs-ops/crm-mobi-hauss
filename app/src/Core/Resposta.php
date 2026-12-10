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

    /** Cabeçalhos enviados em toda página. */
    public static function cabecalhosSeguranca(): void
    {
        if (headers_sent()) {
            return;
        }
        // Origem da CDN das bibliotecas (vazia quando servidas pelo próprio domínio)
        $partes = parse_url(cdn_base());
        $cdn = isset($partes['scheme'], $partes['host']) ? $partes['scheme'] . '://' . $partes['host'] : '';
        $fb = self::$facebookSdk;
        $csp = implode('; ', array_filter([
            "default-src 'self'",
            "script-src 'self' $cdn 'nonce-" . self::nonce() . "'" . ($fb ? ' https://connect.facebook.net' : ''),
            "style-src 'self' $cdn 'nonce-" . self::nonce() . "'",
            "font-src 'self' $cdn",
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

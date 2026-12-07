<?php
// Sessão com cookie HttpOnly + Secure + SameSite e expiração por inatividade.
declare(strict_types=1);

final class Sessao
{
    private const INATIVIDADE_MAX = 8 * 3600; // 8 horas sem uso encerra a sessão

    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) self::INATIVIDADE_MAX);
        // Limpeza automática dos arquivos de sessão antigos (pasta própria)
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        $pasta = STORAGE_DIR . '/sessoes';
        if (!is_dir($pasta)) {
            @mkdir($pasta, 0700, true);
        }
        if (is_dir($pasta) && is_writable($pasta)) {
            session_save_path($pasta);
        }
        session_name('crm_sessao');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => self::caminhoCookie(),
            'secure' => cookie_seguro(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $agora = time();
        $ultimo = (int) ($_SESSION['_ultimo_uso'] ?? $agora);
        if ($agora - $ultimo > self::INATIVIDADE_MAX) {
            self::destruir();
            session_start();
        }
        // Consultas automáticas (alertas a cada 30 s, Kanban a cada 20 s) não contam como uso:
        // uma aba esquecida aberta expira depois das 8 h sem atividade da pessoa
        if (($_SERVER['HTTP_X_POLLING'] ?? '') !== '1' || !isset($_SESSION['_ultimo_uso'])) {
            $_SESSION['_ultimo_uso'] = $agora;
        }
    }

    /** Novo ID de sessão (no login e na troca de senha). */
    public static function regenerar(): void
    {
        session_regenerate_id(true);
    }

    public static function destruir(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_destroy();
        }
    }

    public static function caminhoCookie(): string
    {
        $p = (string) parse_url((string) Config::get('app.url', ''), PHP_URL_PATH);
        return $p === '' ? '/' : rtrim($p, '/') . '/';
    }
}

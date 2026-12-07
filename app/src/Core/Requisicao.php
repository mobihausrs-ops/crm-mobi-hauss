<?php
// Utilidades sobre a requisição atual.
declare(strict_types=1);

final class Requisicao
{
    public static function metodo(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    /** Caminho sem a query string e sem o subdiretório base. */
    public static function caminho(): string
    {
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = (string) parse_url((string) Config::get('app.url', ''), PHP_URL_PATH);
        $base = rtrim($base, '/');
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        $uri = '/' . trim($uri, '/');
        return $uri;
    }

    public static function querJson(): bool
    {
        $aceita = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $tipo = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        return str_contains($aceita, 'application/json') || str_contains($tipo, 'application/json');
    }

    /** Corpo JSON da requisição (limitado a 64 KB). */
    public static function json(): array
    {
        $bruto = file_get_contents('php://input', false, null, 0, 65536);
        $dados = json_decode((string) $bruto, true);
        return is_array($dados) ? $dados : [];
    }
}

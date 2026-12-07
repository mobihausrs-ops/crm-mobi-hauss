<?php
// Lê /app/config.php (segredos ficam só nele, nunca no Git nem no banco).
declare(strict_types=1);

final class Config
{
    private static array $dados = [];
    private static bool $carregado = false;

    public static function carregar(string $arquivo): void
    {
        if (is_file($arquivo)) {
            $dados = require $arquivo;
            self::$dados = is_array($dados) ? $dados : [];
            self::$carregado = true;
        }
    }

    public static function instalado(): bool
    {
        return self::$carregado && is_file(STORAGE_DIR . '/instalado.lock');
    }

    /** Busca com ponto: Config::get('db.host'). */
    public static function get(string $chave, mixed $padrao = null): mixed
    {
        $atual = self::$dados;
        foreach (explode('.', $chave) as $parte) {
            if (!is_array($atual) || !array_key_exists($parte, $atual)) {
                return $padrao;
            }
            $atual = $atual[$parte];
        }
        return $atual;
    }
}

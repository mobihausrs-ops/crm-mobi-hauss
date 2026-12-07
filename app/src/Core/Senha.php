<?php
// Regras de senha: mínimo 8 caracteres, com maiúscula, minúscula e número.
declare(strict_types=1);

final class Senha
{
    /** Devolve a lista de problemas (vazia = senha aceita). */
    public static function problemas(string $senha): array
    {
        $p = [];
        if (mb_strlen($senha) < 8) {
            $p[] = 'ter pelo menos 8 caracteres';
        }
        if (strlen($senha) > 200) {
            $p[] = 'ter no máximo 200 caracteres';
        }
        if (!preg_match('/\p{Lu}/u', $senha)) {
            $p[] = 'ter uma letra maiúscula';
        }
        if (!preg_match('/\p{Ll}/u', $senha)) {
            $p[] = 'ter uma letra minúscula';
        }
        if (!preg_match('/\d/', $senha)) {
            $p[] = 'ter um número';
        }
        return $p;
    }

    public static function mensagem(array $problemas): string
    {
        return 'A senha precisa ' . implode(', ', $problemas) . '.';
    }

    public static function hash(string $senha): string
    {
        return password_hash($senha, PASSWORD_DEFAULT);
    }
}

<?php
// Mensagens de uma única exibição (sucesso, erro, aviso).
declare(strict_types=1);

final class Flash
{
    public static function sucesso(string $msg): void
    {
        self::add('success', $msg);
    }

    public static function erro(string $msg): void
    {
        self::add('danger', $msg);
    }

    public static function aviso(string $msg): void
    {
        self::add('warning', $msg);
    }

    private static function add(string $tipo, string $msg): void
    {
        $_SESSION['_flash'][] = ['tipo' => $tipo, 'msg' => $msg];
    }

    /** Devolve e limpa as mensagens. */
    public static function pegar(): array
    {
        $m = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($m) ? $m : [];
    }

    /** Guarda os campos digitados para reexibir o formulário após erro. */
    public static function guardarAntigos(array $campos): void
    {
        $_SESSION['_antigos'] = $campos;
    }

    public static function antigos(): array
    {
        $a = $_SESSION['_antigos'] ?? [];
        unset($_SESSION['_antigos']);
        return is_array($a) ? $a : [];
    }
}

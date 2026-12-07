<?php
// Tokens do "lembrar de mim" (tabela lembrar_tokens).
declare(strict_types=1);

final class LembrarRepository
{
    public static function criar(int $usuarioId, string $seletor, string $validadorHash, string $expiraEm): void
    {
        Db::q(
            'INSERT INTO lembrar_tokens (usuario_id, seletor, validador_hash, expira_em, criado_em) VALUES (?, ?, ?, ?, ?)',
            [$usuarioId, $seletor, $validadorHash, $expiraEm, agora_utc()]
        );
    }

    public static function buscarValido(string $seletor): ?array
    {
        return Db::linha('SELECT id, usuario_id, validador_hash FROM lembrar_tokens WHERE seletor = ? AND expira_em > ?', [$seletor, agora_utc()]);
    }

    public static function apagar(int $id): void
    {
        Db::q('DELETE FROM lembrar_tokens WHERE id = ?', [$id]);
    }

    public static function apagarPorSeletor(string $seletor): void
    {
        Db::q('DELETE FROM lembrar_tokens WHERE seletor = ?', [$seletor]);
    }

    public static function apagarDoUsuario(int $usuarioId): void
    {
        Db::q('DELETE FROM lembrar_tokens WHERE usuario_id = ?', [$usuarioId]);
    }
}

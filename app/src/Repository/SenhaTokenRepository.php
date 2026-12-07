<?php
// Tokens de recuperação de senha (só o hash é guardado; validade de 1 hora; uso único).
declare(strict_types=1);

final class SenhaTokenRepository
{
    public const VALIDADE_SEGUNDOS = 3600;

    /** Cria um token e devolve o valor em texto (vai só no e-mail). */
    public static function criar(int $usuarioId): string
    {
        // Invalida tokens anteriores ainda não usados
        Db::q('UPDATE senha_tokens SET usado_em = ? WHERE usuario_id = ? AND usado_em IS NULL', [agora_utc(), $usuarioId]);
        $token = bin2hex(random_bytes(32));
        Db::q(
            'INSERT INTO senha_tokens (usuario_id, token_hash, expira_em, criado_em) VALUES (?, ?, ?, ?)',
            [$usuarioId, hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + self::VALIDADE_SEGUNDOS), agora_utc()]
        );
        return $token;
    }

    public static function buscarValido(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Db::linha(
            'SELECT id, usuario_id FROM senha_tokens WHERE token_hash = ? AND usado_em IS NULL AND expira_em > ?',
            [hash('sha256', $token), agora_utc()]
        );
    }

    /** Marca como usado; devolve false se outro pedido já usou (corrida). */
    public static function marcarUsado(int $id): bool
    {
        return Db::q('UPDATE senha_tokens SET usado_em = ? WHERE id = ? AND usado_em IS NULL', [agora_utc(), $id])->rowCount() === 1;
    }
}

<?php
// Acesso à tabela usuarios.
declare(strict_types=1);

final class UsuarioRepository
{
    private const CAMPOS = 'id, nome, email, senha_hash, perfil, ativo, ultimo_login_em, tentativas_login, bloqueado_ate, criado_em, atualizado_em';

    public static function buscar(int $id): ?array
    {
        return Db::linha('SELECT ' . self::CAMPOS . ' FROM usuarios WHERE id = ?', [$id]);
    }

    public static function buscarPorEmail(string $email): ?array
    {
        return Db::linha('SELECT ' . self::CAMPOS . ' FROM usuarios WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public static function todos(): array
    {
        return Db::todas('SELECT id, nome, email, perfil, ativo, ultimo_login_em, bloqueado_ate, criado_em FROM usuarios ORDER BY nome');
    }

    public static function criar(string $nome, string $email, string $senhaHash, string $perfil): int
    {
        Db::q(
            'INSERT INTO usuarios (nome, email, senha_hash, perfil, ativo, criado_em, atualizado_em) VALUES (?, ?, ?, ?, 1, ?, ?)',
            [$nome, mb_strtolower(trim($email)), $senhaHash, $perfil, agora_utc(), agora_utc()]
        );
        return Db::ultimoId();
    }

    public static function atualizar(int $id, string $nome, string $email, string $perfil, int $ativo): void
    {
        Db::q(
            'UPDATE usuarios SET nome = ?, email = ?, perfil = ?, ativo = ?, atualizado_em = ? WHERE id = ?',
            [$nome, mb_strtolower(trim($email)), $perfil, $ativo, agora_utc(), $id]
        );
    }

    public static function trocarSenha(int $id, string $senhaHash): void
    {
        Db::q(
            'UPDATE usuarios SET senha_hash = ?, tentativas_login = 0, bloqueado_ate = NULL, atualizado_em = ? WHERE id = ?',
            [$senhaHash, agora_utc(), $id]
        );
    }

    public static function registrarLogin(int $id): void
    {
        Db::q(
            'UPDATE usuarios SET ultimo_login_em = ?, tentativas_login = 0, bloqueado_ate = NULL WHERE id = ?',
            [agora_utc(), $id]
        );
    }

    /**
     * Soma uma tentativa errada. Ao chegar no máximo, bloqueia pelo tempo definido.
     * Devolve true se bloqueou agora.
     */
    public static function registrarFalha(int $id, int $maximo, int $minutos): bool
    {
        return (bool) Db::transacao(static function () use ($id, $maximo, $minutos): bool {
            $u = Db::linha('SELECT tentativas_login, bloqueado_ate FROM usuarios WHERE id = ? FOR UPDATE', [$id]);
            if (!$u) {
                return false;
            }
            // Já bloqueado (requisições em paralelo): não mexe em nada
            if ($u['bloqueado_ate'] !== null && $u['bloqueado_ate'] > agora_utc()) {
                return true;
            }
            // Bloqueio anterior já venceu: recomeça a contagem
            $tentativas = $u['bloqueado_ate'] !== null ? 1 : (int) $u['tentativas_login'] + 1;
            if ($tentativas >= $maximo) {
                Db::q(
                    'UPDATE usuarios SET tentativas_login = 0, bloqueado_ate = ? WHERE id = ?',
                    [gmdate('Y-m-d H:i:s', time() + $minutos * 60), $id]
                );
                return true;
            }
            Db::q('UPDATE usuarios SET tentativas_login = ?, bloqueado_ate = NULL WHERE id = ?', [$tentativas, $id]);
            return false;
        });
    }

    public static function emailEmUso(string $email, ?int $excetoId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM usuarios WHERE email = ?';
        $p = [mb_strtolower(trim($email))];
        if ($excetoId !== null) {
            $sql .= ' AND id <> ?';
            $p[] = $excetoId;
        }
        return (int) Db::valor($sql, $p) > 0;
    }

    public static function contarGestoresAtivos(): int
    {
        return (int) Db::valor("SELECT COUNT(*) FROM usuarios WHERE perfil = 'gestor' AND ativo = 1");
    }
}

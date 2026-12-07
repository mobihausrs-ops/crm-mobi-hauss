<?php
// Notificações internas (sino do cabeçalho). A chave evita notificação repetida.
declare(strict_types=1);

final class NotificacaoRepository
{
    /** Cria se a chave ainda não existe. Devolve true se criou. */
    public static function criar(int $usuarioId, string $tipo, string $texto, ?string $link, ?string $chave, ?int $oportunidadeId = null): bool
    {
        $st = Db::q(
            'INSERT IGNORE INTO notificacoes (usuario_id, tipo, texto, link, chave, oportunidade_id, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$usuarioId, $tipo, mb_substr($texto, 0, 255), $link, $chave, $oportunidadeId, agora_utc()]
        );
        return $st->rowCount() === 1;
    }

    public static function naoLidas(int $usuarioId): int
    {
        return (int) Db::valor('SELECT COUNT(*) FROM notificacoes WHERE usuario_id = ? AND lida_em IS NULL', [$usuarioId]);
    }

    public static function ultimas(int $usuarioId, int $limite = 15): array
    {
        return Db::todas(
            'SELECT id, tipo, texto, link, lida_em, criado_em FROM notificacoes WHERE usuario_id = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $limite)),
            [$usuarioId]
        );
    }

    public static function marcarLidas(int $usuarioId): void
    {
        Db::q('UPDATE notificacoes SET lida_em = ? WHERE usuario_id = ? AND lida_em IS NULL', [agora_utc(), $usuarioId]);
    }

    /** Limpeza: lidas há mais de 90 dias. */
    public static function limparAntigas(): void
    {
        Db::q('DELETE FROM notificacoes WHERE lida_em IS NOT NULL AND lida_em < ?', [gmdate('Y-m-d H:i:s', time() - 90 * 86400)]);
    }
}

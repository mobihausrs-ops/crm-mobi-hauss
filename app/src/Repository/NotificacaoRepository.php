<?php
// Notificações internas (sino do cabeçalho). A chave evita notificação repetida.
declare(strict_types=1);

final class NotificacaoRepository
{
    /** Cria se a chave ainda não existe. Devolve true se criou. */
    public static function criar(int $usuarioId, string $tipo, string $texto, ?string $link, ?string $chave, ?int $oportunidadeId = null): bool
    {
        $st = Db::q(
            'INSERT INTO notificacoes (usuario_id, tipo, texto, link, chave, oportunidade_id, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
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

    /** Marca como lidas só as notificações que a pessoa viu (ids exibidos no sino), sempre do próprio usuário. */
    public static function marcarLidas(int $usuarioId, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
        if (!$ids) {
            return 0;
        }
        $ids = array_slice($ids, 0, 50);
        $marc = implode(',', array_fill(0, count($ids), '?'));
        return Db::q(
            "UPDATE notificacoes SET lida_em = ? WHERE usuario_id = ? AND lida_em IS NULL AND id IN ($marc)",
            array_merge([agora_utc(), $usuarioId], $ids)
        )->rowCount();
    }

    /** Limpeza: lidas há mais de 90 dias, em lotes (chamada por Manutencao::executar no cron). Devolve quantas apagou. */
    public static function limparAntigas(int $lote = 5000): int
    {
        return Db::q('DELETE FROM notificacoes WHERE lida_em IS NOT NULL AND lida_em < ? ORDER BY id LIMIT ' . max(1, min(50000, $lote)),
            [gmdate('Y-m-d H:i:s', time() - 90 * 86400)])->rowCount();
    }
}

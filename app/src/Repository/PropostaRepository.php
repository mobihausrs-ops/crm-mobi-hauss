<?php
// Propostas versionadas (v1, v2...). valor_orcamento da oportunidade = última versão enviada.
declare(strict_types=1);

final class PropostaRepository
{
    public static function daOportunidade(int $oportunidadeId): array
    {
        return Db::todas('SELECT * FROM propostas WHERE oportunidade_id = ? ORDER BY versao DESC', [$oportunidadeId]);
    }

    public static function buscar(int $id, int $oportunidadeId): ?array
    {
        return Db::linha('SELECT * FROM propostas WHERE id = ? AND oportunidade_id = ?', [$id, $oportunidadeId]);
    }

    public static function proximaVersao(int $oportunidadeId): int
    {
        return (int) Db::valor('SELECT COALESCE(MAX(versao), 0) + 1 FROM propostas WHERE oportunidade_id = ?', [$oportunidadeId]);
    }

    public static function criar(array $d): int
    {
        $d['criado_em'] = agora_utc();
        $d['atualizado_em'] = agora_utc();
        $cols = implode(', ', array_keys($d));
        $marc = implode(', ', array_fill(0, count($d), '?'));
        Db::q("INSERT INTO propostas ($cols) VALUES ($marc)", array_values($d));
        return Db::ultimoId();
    }

    public static function atualizar(int $id, array $d): void
    {
        $sets = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($d)));
        Db::q("UPDATE propostas SET $sets, atualizado_em = ? WHERE id = ?", array_merge(array_values($d), [agora_utc(), $id]));
    }

    /** Última versão enviada (status enviada, aceita ou recusada), pela maior versão. */
    public static function ultimaEnviada(int $oportunidadeId): ?array
    {
        return Db::linha(
            "SELECT * FROM propostas WHERE oportunidade_id = ? AND enviada_em IS NOT NULL AND status IN ('enviada','aceita','recusada')
             ORDER BY versao DESC LIMIT 1",
            [$oportunidadeId]
        );
    }

    /** Marca as versões enviadas anteriores como substituídas. */
    public static function substituirAnteriores(int $oportunidadeId, int $versao): void
    {
        Db::q(
            "UPDATE propostas SET status = 'substituida', atualizado_em = ? WHERE oportunidade_id = ? AND versao < ? AND status = 'enviada'",
            [agora_utc(), $oportunidadeId, $versao]
        );
    }

    public static function arquivosDasOportunidades(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marc = implode(',', array_fill(0, count($ids), '?'));
        return Db::todas("SELECT arquivo FROM propostas WHERE oportunidade_id IN ($marc) AND arquivo IS NOT NULL", array_values($ids));
    }
}

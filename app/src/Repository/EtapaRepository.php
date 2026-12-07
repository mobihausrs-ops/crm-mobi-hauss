<?php
// Etapas dos funis (tabela etapas).
// Regras de negócio usam o TIPO e os marcadores, nunca o nome da etapa.
declare(strict_types=1);

final class EtapaRepository
{
    public const TIPOS = [
        'aberta' => 'Aberta',
        'ganho' => 'Ganho (venda)',
        'perdido' => 'Perdido',
        'nao_qualificado' => 'Não qualificado',
        'cancelado' => 'Cancelado',
    ];

    public static function doFunil(int $funilId): array
    {
        return Db::todas(
            'SELECT id, funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, ativa, dias_parada
             FROM etapas WHERE funil_id = ? ORDER BY ordem, id',
            [$funilId]
        );
    }

    public static function buscar(int $id): ?array
    {
        return Db::linha(
            'SELECT id, funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, ativa, dias_parada
             FROM etapas WHERE id = ?',
            [$id]
        );
    }

    public static function criar(int $funilId, array $d): int
    {
        $ordem = (int) Db::valor('SELECT COALESCE(MAX(ordem), 0) + 1 FROM etapas WHERE funil_id = ?', [$funilId]);
        Db::q(
            'INSERT INTO etapas (funil_id, nome, ordem, tipo, cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, dias_parada, ativa, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$funilId, $d['nome'], $ordem, $d['tipo'], $d['cor'], $d['probabilidade'], $d['exige_valor_orcamento'], $d['exige_motivo'], $d['marca_qualificado'], $d['dias_parada'] ?? null, $d['ativa'], agora_utc(), agora_utc()]
        );
        return Db::ultimoId();
    }

    public static function atualizar(int $id, array $d): void
    {
        Db::q(
            'UPDATE etapas SET nome = ?, tipo = ?, cor = ?, probabilidade = ?, exige_valor_orcamento = ?, exige_motivo = ?, marca_qualificado = ?, dias_parada = ?, ativa = ?, atualizado_em = ?
             WHERE id = ?',
            [$d['nome'], $d['tipo'], $d['cor'], $d['probabilidade'], $d['exige_valor_orcamento'], $d['exige_motivo'], $d['marca_qualificado'], $d['dias_parada'] ?? null, $d['ativa'], agora_utc(), $id]
        );
    }

    /** Grava a nova ordem; só aceita etapas do próprio funil. */
    public static function ordenar(int $funilId, array $ids): void
    {
        Db::transacao(static function () use ($funilId, $ids): void {
            foreach (array_values($ids) as $i => $id) {
                Db::q('UPDATE etapas SET ordem = ?, atualizado_em = ? WHERE id = ? AND funil_id = ?', [$i + 1, agora_utc(), (int) $id, $funilId]);
            }
        });
    }

    /** Quantas etapas do tipo "aberta" estão ativas no funil. */
    public static function contarAbertasAtivas(int $funilId): int
    {
        return (int) Db::valor("SELECT COUNT(*) FROM etapas WHERE funil_id = ? AND tipo = 'aberta' AND ativa = 1", [$funilId]);
    }

    /** Quantas oportunidades (não excluídas) estão na etapa. */
    public static function contarOportunidades(int $etapaId): int
    {
        return (int) Db::valor('SELECT COUNT(*) FROM oportunidades WHERE etapa_id = ? AND excluido_em IS NULL', [$etapaId]);
    }
}

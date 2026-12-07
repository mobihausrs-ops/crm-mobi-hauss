<?php
// Listas configuráveis (tabela listas): linha, origem, motivos etc.
declare(strict_types=1);

final class ListaRepository
{
    public const TIPOS = [
        'linha' => 'Linhas de produto',
        'tipo_produto' => 'Tipos de produto',
        'origem' => 'Origens do lead',
        'situacao_imovel' => 'Situação do imóvel',
        'faixa_orcamento' => 'Faixas de orçamento',
        'motivo_perda' => 'Motivos de perda',
        'motivo_nao_qualificado' => 'Motivos de não qualificação',
        'motivo_cancelamento' => 'Motivos de cancelamento',
        'tipo_anotacao' => 'Tipos de anotação',
    ];

    public static function doTipo(string $tipo, bool $soAtivos = false): array
    {
        $sql = 'SELECT id, tipo, valor, ordem, ativo, margem_percentual FROM listas WHERE tipo = ?';
        if ($soAtivos) {
            $sql .= ' AND ativo = 1';
        }
        return Db::todas($sql . ' ORDER BY ordem, id', [$tipo]);
    }

    public static function buscar(int $id): ?array
    {
        return Db::linha('SELECT id, tipo, valor, ordem, ativo, margem_percentual FROM listas WHERE id = ?', [$id]);
    }

    public static function existeValor(string $tipo, string $valor, ?int $excetoId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM listas WHERE tipo = ? AND valor = ?';
        $p = [$tipo, $valor];
        if ($excetoId !== null) {
            $sql .= ' AND id <> ?';
            $p[] = $excetoId;
        }
        return (int) Db::valor($sql, $p) > 0;
    }

    public static function criar(string $tipo, string $valor, ?string $margem): int
    {
        $ordem = (int) Db::valor('SELECT COALESCE(MAX(ordem), 0) + 1 FROM listas WHERE tipo = ?', [$tipo]);
        Db::q(
            'INSERT INTO listas (tipo, valor, ordem, ativo, margem_percentual, criado_em, atualizado_em) VALUES (?, ?, ?, 1, ?, ?, ?)',
            [$tipo, $valor, $ordem, $margem, agora_utc(), agora_utc()]
        );
        return Db::ultimoId();
    }

    public static function atualizar(int $id, string $valor, int $ativo, ?string $margem): void
    {
        Db::q(
            'UPDATE listas SET valor = ?, ativo = ?, margem_percentual = ?, atualizado_em = ? WHERE id = ?',
            [$valor, $ativo, $margem, agora_utc(), $id]
        );
    }

    public static function ordenar(string $tipo, array $ids): void
    {
        Db::transacao(static function () use ($tipo, $ids): void {
            foreach (array_values($ids) as $i => $id) {
                Db::q('UPDATE listas SET ordem = ?, atualizado_em = ? WHERE id = ? AND tipo = ?', [$i + 1, agora_utc(), (int) $id, $tipo]);
            }
        });
    }
}

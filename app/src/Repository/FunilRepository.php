<?php
// Funis (tabela funis).
declare(strict_types=1);

final class FunilRepository
{
    public static function todos(): array
    {
        return Db::todas(
            'SELECT f.id, f.nome, f.tipo_produto_id, f.ordem, f.ativo, l.valor AS tipo_produto
             FROM funis f LEFT JOIN listas l ON l.id = f.tipo_produto_id
             ORDER BY f.ordem, f.id'
        );
    }

    public static function buscar(int $id): ?array
    {
        return Db::linha('SELECT id, nome, tipo_produto_id, ordem, ativo FROM funis WHERE id = ?', [$id]);
    }

    public static function criar(string $nome, ?int $tipoProdutoId): int
    {
        $ordem = (int) Db::valor('SELECT COALESCE(MAX(ordem), 0) + 1 FROM funis');
        Db::q(
            'INSERT INTO funis (nome, tipo_produto_id, ordem, ativo, criado_em, atualizado_em) VALUES (?, ?, ?, 1, ?, ?)',
            [$nome, $tipoProdutoId, $ordem, agora_utc(), agora_utc()]
        );
        return Db::ultimoId();
    }

    public static function atualizar(int $id, string $nome, ?int $tipoProdutoId, int $ativo): void
    {
        Db::q(
            'UPDATE funis SET nome = ?, tipo_produto_id = ?, ativo = ?, atualizado_em = ? WHERE id = ?',
            [$nome, $tipoProdutoId, $ativo, agora_utc(), $id]
        );
    }

    /** Quantas oportunidades (não excluídas) estão no funil. */
    public static function contarOportunidades(int $funilId): int
    {
        return (int) Db::valor('SELECT COUNT(*) FROM oportunidades WHERE funil_id = ? AND excluido_em IS NULL', [$funilId]);
    }

    /** Grava a nova ordem a partir de uma lista de IDs. */
    public static function ordenar(array $ids): void
    {
        Db::transacao(static function () use ($ids): void {
            foreach (array_values($ids) as $i => $id) {
                Db::q('UPDATE funis SET ordem = ?, atualizado_em = ? WHERE id = ?', [$i + 1, agora_utc(), (int) $id]);
            }
        });
    }
}

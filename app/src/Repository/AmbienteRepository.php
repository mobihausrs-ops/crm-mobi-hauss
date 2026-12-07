<?php
// Ambientes de uma oportunidade (cozinha + quarto + closet...). A soma dos valores é o valor da venda.
declare(strict_types=1);

final class AmbienteRepository
{
    public static function daOportunidade(int $oportunidadeId): array
    {
        return Db::todas(
            'SELECT a.id, a.linha_id, a.descricao, a.valor, l.valor AS linha
             FROM oportunidade_ambientes a LEFT JOIN listas l ON l.id = a.linha_id
             WHERE a.oportunidade_id = ? ORDER BY a.id',
            [$oportunidadeId]
        );
    }

    public static function buscar(int $id, int $oportunidadeId): ?array
    {
        return Db::linha('SELECT * FROM oportunidade_ambientes WHERE id = ? AND oportunidade_id = ?', [$id, $oportunidadeId]);
    }

    public static function criar(int $oportunidadeId, ?int $linhaId, ?string $descricao, ?string $valor): int
    {
        Db::q(
            'INSERT INTO oportunidade_ambientes (oportunidade_id, linha_id, descricao, valor, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?)',
            [$oportunidadeId, $linhaId, $descricao, $valor, agora_utc(), agora_utc()]
        );
        return Db::ultimoId();
    }

    public static function atualizar(int $id, ?int $linhaId, ?string $descricao, ?string $valor): void
    {
        Db::q('UPDATE oportunidade_ambientes SET linha_id = ?, descricao = ?, valor = ?, atualizado_em = ? WHERE id = ?', [$linhaId, $descricao, $valor, agora_utc(), $id]);
    }

    public static function apagar(int $id): void
    {
        Db::q('DELETE FROM oportunidade_ambientes WHERE id = ?', [$id]);
    }

    /** Soma dos valores (null se nenhum ambiente tem valor). */
    public static function soma(int $oportunidadeId): ?string
    {
        $s = Db::valor('SELECT SUM(valor) FROM oportunidade_ambientes WHERE oportunidade_id = ? AND valor IS NOT NULL', [$oportunidadeId]);
        return $s === null ? null : number_format((float) $s, 2, '.', '');
    }
}

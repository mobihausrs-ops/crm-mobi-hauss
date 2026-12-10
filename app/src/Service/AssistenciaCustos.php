<?php
// Lote 4 (4.4): custo da assistência técnica: peças usadas (descrição, quantidade, custo unitário), mão de obra e total,
// e a linha do produto (padrão: linha principal da venda). Contas em centavos inteiros (Dinheiro); o total é sempre
// calculado aqui, nunca vem da tela. Edita: gestor e o vendedor do lead (mesma regra de abrir/resolver assistência).
// Painel: custo por linha no período, só gestor (data de referência: resolução; sem resolução, abertura).
declare(strict_types=1);

final class AssistenciaCustos
{
    public const MAX_PECAS = 30;
    private const QTD_MAX = 1000000;      // 10.000,00 unidades (em centésimos)
    private const UNIT_MAX = 100000000;   // R$ 1.000.000,00

    /** Custos por assistência: [assistencia_id => ['custo' => linha|null, 'pecas' => [...]]]. */
    public static function dasAssistencias(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $r = array_fill_keys($ids, ['custo' => null, 'pecas' => []]);
        foreach (Db::todas("SELECT ac.*, l.valor AS linha FROM assistencia_custos ac LEFT JOIN listas l ON l.id = ac.linha_id WHERE ac.assistencia_id IN ($in)", $ids) as $c) {
            $r[(int) $c['assistencia_id']]['custo'] = $c;
        }
        foreach (Db::todas("SELECT * FROM assistencia_pecas WHERE assistencia_id IN ($in) ORDER BY id", $ids) as $p) {
            $r[(int) $p['assistencia_id']]['pecas'][] = $p;
        }
        return $r;
    }

    /**
     * Grava peças (listas paralelas peca_descricao[], peca_qtd[], peca_unit[]), mão de obra e linha. Linhas de peça
     * totalmente vazias são ignoradas. Devolve o total em centavos.
     */
    public static function salvar(int $assistenciaId, array $post): int
    {
        $lista = static fn(string $k): array => is_array($post[$k] ?? null) ? array_values($post[$k]) : [];
        $item = static fn(array $l, int $i, int $max): string => is_string($l[$i] ?? null) ? mb_substr(trim($l[$i]), 0, $max) : '';
        $desc = $lista('peca_descricao');
        $qtds = $lista('peca_qtd');
        $units = $lista('peca_unit');
        $pecas = [];
        $totalPecas = 0;
        for ($i = 0, $n = max(count($desc), count($qtds), count($units)); $i < $n; $i++) {
            $d = $item($desc, $i, 150);
            $q = $item($qtds, $i, 12);
            $u = $item($units, $i, 20);
            if ($d === '' && $q === '' && $u === '') {
                continue;
            }
            $num = $i + 1;
            if ($d === '') {
                throw new ErroValidacao("Descreva a peça $num.");
            }
            $qc = Dinheiro::doTexto($q === '' ? '1' : $q); // quantidade em centésimos (aceita 2,5)
            if ($qc === null || $qc <= 0 || $qc > self::QTD_MAX) {
                throw new ErroValidacao("Quantidade inválida na peça $num.");
            }
            $uc = Dinheiro::doTexto($u === '' ? '0' : $u);
            if ($uc === null || $uc > self::UNIT_MAX) {
                throw new ErroValidacao("Custo unitário inválido na peça $num.");
            }
            $tot = intdiv($qc * $uc + 50, 100); // arredonda meio centavo para cima
            $pecas[] = [$d, Dinheiro::paraBanco($qc), Dinheiro::paraBanco($uc), Dinheiro::paraBanco($tot)];
            $totalPecas += $tot;
        }
        if (count($pecas) > self::MAX_PECAS) {
            throw new ErroValidacao('Cada assistência aceita até ' . self::MAX_PECAS . ' peças.');
        }
        $mo = is_string($post['mao_obra'] ?? null) ? trim($post['mao_obra']) : '';
        $moc = Dinheiro::doTexto($mo === '' ? '0' : $mo);
        if ($moc === null || $moc > self::UNIT_MAX) {
            throw new ErroValidacao('Custo de mão de obra inválido.');
        }
        $linha = is_string($post['linha_id'] ?? null) && ctype_digit($post['linha_id']) ? (int) $post['linha_id'] : null;
        if ($linha && !Db::valor("SELECT 1 FROM listas WHERE id = ? AND tipo = 'linha'", [$linha])) {
            throw new ErroValidacao('Escolha uma linha de produto válida.');
        }
        $total = $totalPecas + $moc;
        if ($total > Dinheiro::MAXIMO) {
            throw new ErroValidacao('Total grande demais.');
        }
        Db::transacao(static function () use ($assistenciaId, $pecas, $totalPecas, $moc, $total, $linha): void {
            Db::valor('SELECT id FROM assistencias WHERE id = ? FOR UPDATE', [$assistenciaId]);
            Db::q('DELETE FROM assistencia_pecas WHERE assistencia_id = ?', [$assistenciaId]);
            foreach ($pecas as $p) {
                Db::q('INSERT INTO assistencia_pecas (assistencia_id, descricao, quantidade, custo_unitario, total) VALUES (?, ?, ?, ?, ?)', array_merge([$assistenciaId], $p));
            }
            Db::q('INSERT INTO assistencia_custos (assistencia_id, linha_id, mao_obra, total_pecas, total, atualizado_por, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE linha_id = VALUES(linha_id), mao_obra = VALUES(mao_obra), total_pecas = VALUES(total_pecas), total = VALUES(total),
                   atualizado_por = VALUES(atualizado_por), atualizado_em = VALUES(atualizado_em)',
                [$assistenciaId, $linha, Dinheiro::paraBanco($moc), Dinheiro::paraBanco($totalPecas), Dinheiro::paraBanco($total), Auth::id(), agora_utc()]);
        });
        return $total;
    }

    /** Painel (gestor): custo por linha das assistências do período, com os filtros do painel. */
    public static function porLinha(array $f): array
    {
        [$w, $p] = PainelFiltro::where($f);
        [$de, $ate] = Periodo::intervaloUtc((string) $f['de'], (string) $f['ate']);
        $linhas = Db::todas(
            "SELECT ac.linha_id, l.valor AS linha, COUNT(*) AS n, SUM(ac.total_pecas) AS pecas, SUM(ac.mao_obra) AS mao_obra, SUM(ac.total) AS total
             FROM assistencia_custos ac
             JOIN assistencias a ON a.id = ac.assistencia_id
             JOIN pedidos pd ON pd.id = a.pedido_id
             JOIN oportunidades o ON o.id = pd.oportunidade_id
             LEFT JOIN listas l ON l.id = ac.linha_id
             WHERE COALESCE(a.resolvida_em, a.aberta_em) >= ? AND COALESCE(a.resolvida_em, a.aberta_em) < ? AND $w
             GROUP BY ac.linha_id, l.valor ORDER BY SUM(ac.total) DESC",
            array_merge([$de, $ate], $p)
        );
        $tot = ['n' => 0, 'pecas' => 0, 'mao_obra' => 0, 'total' => 0];
        foreach ($linhas as &$l) {
            foreach (['pecas', 'mao_obra', 'total'] as $k) {
                $l[$k] = Dinheiro::doBanco($l[$k]);
                $tot[$k] += $l[$k];
            }
            $l['n'] = (int) $l['n'];
            $tot['n'] += $l['n'];
        }
        return ['linhas' => $linhas, 'total' => $tot];
    }
}

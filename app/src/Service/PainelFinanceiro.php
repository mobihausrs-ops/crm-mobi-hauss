<?php
// Lote 3 (v1.3.0), item 3.5: painel financeiro por mês de um ano (no escopo do usuário: vendedor só os pedidos dele).
// - Previsto no mês = entrada e parcelas (não canceladas) com vencimento no mês, pagas ou não.
// - Recebido no mês = recebimentos não estornados com data no mês (inclui recebimento sem parcela).
// Só gestor (o vendedor nunca vê investimento, custos nem ROAS — regra da Etapa 7):
// - Investimento = Meta Ads no nível anúncio, no mês (mesma fonte do Painel de tráfego).
// - Vendas de anúncio com 1º recebimento no mês = pedidos (não cancelados) de oportunidades com campanha cujo PRIMEIRO
//   recebimento não estornado caiu no mês (cada venda conta uma vez, no mês em que o dinheiro começou a entrar).
// - Custo por venda recebida = investimento do mês ÷ essas vendas.
// - Recebido de anúncio = recebimentos do mês de vendas com campanha; retorno sobre o recebido = esse valor ÷ investimento.
declare(strict_types=1);

final class PainelFinanceiro
{
    public static function dados(int $ano, bool $fin): array
    {
        [$esc, $p] = Acesso::escopoPedidos('p');
        $w = "($esc) AND o.excluido_em IS NULL";
        $ini = $ano . '-01-01';
        $fim = ($ano + 1) . '-01-01';
        $meses = [];
        for ($m = 1; $m <= 12; $m++) {
            $meses[sprintf('%04d-%02d', $ano, $m)] = ['previsto' => 0, 'recebido' => 0, 'investimento' => null, 'vendas_receb' => 0, 'recebido_anuncio' => 0];
        }
        $join = 'JOIN pedidos p ON p.id = x.pedido_id JOIN oportunidades o ON o.id = p.oportunidade_id';
        foreach (Db::todas(
            "SELECT DATE_FORMAT(x.vencimento, '%Y-%m') AS m, SUM(x.valor) AS v FROM financeiro_parcelas x $join
             WHERE $w AND x.status <> 'cancelada' AND x.vencimento >= ? AND x.vencimento < ? GROUP BY m",
            array_merge($p, [$ini, $fim])
        ) as $l) {
            $meses[$l['m']]['previsto'] = Dinheiro::doBanco($l['v']);
        }
        foreach (Db::todas(
            "SELECT DATE_FORMAT(x.data_recebimento, '%Y-%m') AS m, SUM(x.valor) AS v, SUM(IF(o.campanha_id IS NOT NULL, x.valor, 0)) AS va
             FROM financeiro_recebimentos x $join
             WHERE $w AND x.estornado_em IS NULL AND x.data_recebimento >= ? AND x.data_recebimento < ? GROUP BY m",
            array_merge($p, [$ini, $fim])
        ) as $l) {
            $meses[$l['m']]['recebido'] = Dinheiro::doBanco($l['v']);
            $meses[$l['m']]['recebido_anuncio'] = Dinheiro::doBanco($l['va']);
        }
        if ($fin) {
            foreach (Db::todas(
                "SELECT DATE_FORMAT(i.data, '%Y-%m') AS m, SUM(i.investimento) AS v FROM meta_insights_diarios i
                 WHERE i.nivel = 'anuncio' AND i.data >= ? AND i.data < ? GROUP BY m",
                [$ini, $fim]
            ) as $l) {
                $meses[$l['m']]['investimento'] = Dinheiro::doBanco($l['v']);
            }
            foreach (Db::todas(
                "SELECT DATE_FORMAT(pr.primeiro, '%Y-%m') AS m, COUNT(*) AS n FROM (
                    SELECT x.pedido_id, MIN(x.data_recebimento) AS primeiro FROM financeiro_recebimentos x $join
                    WHERE $w AND x.estornado_em IS NULL AND o.campanha_id IS NOT NULL AND p.cancelado_em IS NULL GROUP BY x.pedido_id
                 ) pr WHERE pr.primeiro >= ? AND pr.primeiro < ? GROUP BY m",
                array_merge($p, [$ini, $fim])
            ) as $l) {
                $meses[$l['m']]['vendas_receb'] = (int) $l['n'];
            }
        }
        $tot = ['previsto' => 0, 'recebido' => 0, 'investimento' => 0, 'vendas_receb' => 0, 'recebido_anuncio' => 0];
        foreach ($meses as $k => &$x) {
            foreach ($tot as $c => $_) {
                $tot[$c] += (int) $x[$c];
            }
            $x['custo_venda'] = $fin && $x['vendas_receb'] > 0 && $x['investimento'] !== null ? intdiv($x['investimento'] + intdiv($x['vendas_receb'], 2), $x['vendas_receb']) : null;
            $x['retorno'] = $fin && (int) $x['investimento'] > 0 ? round($x['recebido_anuncio'] / $x['investimento'], 2) : null;
        }
        unset($x);
        $tot['custo_venda'] = $fin && $tot['vendas_receb'] > 0 ? intdiv($tot['investimento'] + intdiv($tot['vendas_receb'], 2), $tot['vendas_receb']) : null;
        $tot['retorno'] = $fin && $tot['investimento'] > 0 ? round($tot['recebido_anuncio'] / $tot['investimento'], 2) : null;
        if (!$fin) {
            foreach ($meses as &$x) {
                unset($x['investimento'], $x['vendas_receb'], $x['recebido_anuncio'], $x['custo_venda'], $x['retorno']);
            }
            unset($x);
            $tot = ['previsto' => $tot['previsto'], 'recebido' => $tot['recebido']];
        }
        return ['meses' => $meses, 'total' => $tot];
    }
}

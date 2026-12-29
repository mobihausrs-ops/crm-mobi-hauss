<?php
// Relatório de gestão (28/12/2026): visão do mês para os proprietários, SÓ gestor (o controller exige).
// Reaproveita os cálculos já testados dos painéis, com o filtro do mês (RelatorioMes::filtro, vendas pela data da venda):
// - PainelTrafego: vendas, faturamento, ticket, investimento, custos, ROAS, funil do anúncio, campanhas e linhas.
// - PainelAtendimento: tempo de resposta, faixas de tempo × conversão, motivos de perda e vendedores.
// - PainelFinanceiro: previsto × recebido do mês (escopo de pedidos do gestor = todos).
// Cálculos próprios daqui (só consultas agregadas; leads de teste, excluídos e vendas canceladas sempre fora):
// - Ritmo: faturamento acumulado por dia do mês × reta da meta × mês anterior acumulado.
// - ROAS sobre margem do mês: lucro das vendas de anúncio (margem do tipo de produto; sem ela, a da linha principal)
//   ÷ investimento; se alguma venda de anúncio não tem margem nenhuma, fica "—" (mesma regra do painel de tráfego).
declare(strict_types=1);

final class RelatorioGestao
{
    private const VENDA = "(e.tipo = 'ganho' AND o.data_venda IS NOT NULL AND o.cancelado_em IS NULL AND o.excluido_em IS NULL AND o.is_teste = 0)";

    public static function dados(array $f): array
    {
        $t = PainelTrafego::dados($f);
        $a = PainelAtendimento::dados($f);
        $c = [];
        foreach ($t['cartoes'] as $x) {
            $c[$x['chave']] = $x;
        }
        foreach ($a['cartoes'] as $x) {
            $c['at_' . $x['chave']] = $x;
        }
        $meta = Db::linha('SELECT meta_vendas_qtd, meta_vendas_valor FROM metas WHERE mes = ? AND usuario_id IS NULL', [$f['mes']]);
        $metaValor = $meta && $meta['meta_vendas_valor'] !== null ? (float) $meta['meta_vendas_valor'] : null;
        $metaQtd = $meta && $meta['meta_vendas_qtd'] !== null ? (int) $meta['meta_vendas_qtd'] : null;
        $fat = (float) ($c['faturamento']['valor'] ?? 0);
        $vendas = (int) ($c['vendas']['valor'] ?? 0);
        $ritmo = self::ritmo($f, $metaValor);
        return [
            'cartoes' => $c,
            'meta' => [
                'valor' => $metaValor, 'qtd' => $metaQtd,
                'pct_valor' => $metaValor ? PainelTrafego::div($fat, $metaValor, 100) : null,
                'pct_qtd' => $metaQtd ? PainelTrafego::div($vendas, $metaQtd, 100) : null,
                'falta' => $metaValor !== null ? max(0.0, $metaValor - $fat) : null,
                'projecao' => $ritmo['projecao'],
            ],
            'ritmo' => $ritmo,
            'margem' => self::roasMargem($f, (float) ($c['investimento']['valor'] ?? 0)),
            'funil' => $t['funil'],
            'campanhas' => self::campanhas($t['campanhas']['linhas'] ?? []),
            'linhas' => array_values(array_filter($t['linhas'], static fn(array $l): bool => $l['vendas'] > 0 || $l['investimento'] > 0)),
            'vendedores' => RelatorioComercial::equipe($f, (int) $a['prazo']),
            'faixas' => $a['faixas'],
            'motivos' => array_slice($a['motivos']['perda'], 0, 5),
            'prazo' => $a['prazo'],
            'financeiro' => self::financeiro($f),
            'qualidade' => $t['qualidade'],
        ];
    }

    /** Campanhas de anúncio do mês (só as que gastaram ou venderam), ordenadas por faturamento; sem a linha "sem campanha". */
    private static function campanhas(array $linhas): array
    {
        $r = [];
        foreach ($linhas as $l) {
            if (($l['nivel'] ?? '') !== 'campanha' || (string) ($l['id'] ?? '') === '' || (float) ($l['investimento'] ?? 0) <= 0 && (int) $l['vendas'] === 0) {
                continue;
            }
            unset($l['filhos']);
            $r[] = $l;
        }
        usort($r, static fn(array $x, array $y): int => [(float) $y['faturamento'], (float) $y['investimento']] <=> [(float) $x['faturamento'], (float) $x['investimento']]);
        return array_slice($r, 0, 8);
    }

    /**
     * Faturamento acumulado dia a dia no mês (pela data da venda) e no mês anterior, mais a reta da meta.
     * Projeção (só mês em andamento): faturamento ÷ dias passados × dias do mês.
     */
    private static function ritmo(array $f, ?float $metaValor): array
    {
        $porDia = static function (string $de, string $ate): array {
            $r = [];
            foreach (Db::todas(
                'SELECT DAY(o.data_venda) AS d, SUM(o.valor_venda) AS v FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
                 WHERE ' . self::VENDA . ' AND o.data_venda BETWEEN ? AND ? GROUP BY d',
                [$de, $ate]
            ) as $l) {
                $r[(int) $l['d']] = (float) $l['v'];
            }
            return $r;
        };
        $atual = $porDia($f['de'], $f['ate']);
        $antFim = (new DateTimeImmutable($f['ant_de']))->format('Y-m-t'); // o mês anterior inteiro, para comparar a curva
        $anterior = $porDia($f['ant_de'], $antFim);
        $diasAnt = (int) (new DateTimeImmutable($f['ant_de']))->format('t');
        $dias = [];
        $acum = 0.0;
        $acumAnt = 0.0;
        for ($d = 1; $d <= $f['dias_mes']; $d++) {
            $acum += $atual[$d] ?? 0.0;
            $acumAnt += $anterior[$d] ?? 0.0;
            $dias[] = [
                'dia' => $d,
                'acumulado' => $d <= $f['dias_passados'] ? round($acum, 2) : null,
                'anterior' => $d <= $diasAnt ? round($acumAnt, 2) : null,
                'meta' => $metaValor !== null ? round($metaValor * $d / $f['dias_mes'], 2) : null,
            ];
        }
        $total = array_sum($atual);
        return [
            'dias' => $dias,
            'projecao' => $f['em_andamento'] && $f['dias_passados'] > 0 ? round($total / $f['dias_passados'] * $f['dias_mes'], 2) : null,
            'total_anterior' => round(array_sum($anterior), 2),
        ];
    }

    /** ROAS sobre margem do mês inteiro (todas as vendas de anúncio do mês pela data da venda). */
    private static function roasMargem(array $f, float $investimento): array
    {
        $l = Db::linha(
            "SELECT COALESCE(SUM(o.valor_venda), 0) AS fat,
                    COALESCE(SUM(o.valor_venda * COALESCE(tp.margem_percentual, ml.margem_percentual, 0) / 100), 0) AS lucro,
                    COALESCE(SUM(IF(COALESCE(tp.margem_percentual, ml.margem_percentual) IS NULL, o.valor_venda, 0)), 0) AS sem_margem
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             LEFT JOIN listas tp ON tp.id = o.tipo_produto_id
             LEFT JOIN listas ml ON ml.id = o.linha_principal_id
             WHERE " . self::VENDA . ' AND o.campanha_id IS NOT NULL AND o.data_venda BETWEEN ? AND ?',
            [$f['de'], $f['ate']]
        ) ?? ['fat' => 0, 'lucro' => 0, 'sem_margem' => 0];
        $fat = (float) $l['fat'];
        $semMargem = (float) $l['sem_margem'] > 0.005;
        $lucro = (float) $l['lucro'];
        return [
            'margem' => $fat > 0 && !$semMargem ? round($lucro / $fat * 100, 1) : null,
            'lucro' => $semMargem ? null : round($lucro, 2),
            'roas_margem' => $investimento > 0 && !$semMargem && $fat > 0 ? round($lucro / $investimento, 2) : null,
            'sem_margem' => $semMargem,
        ];
    }

    /** Previsto × recebido do mês (em reais) e do mês anterior. */
    private static function financeiro(array $f): array
    {
        $mes = $f['mes'];
        $ant = $f['mes_anterior'];
        $ano = (int) substr($mes, 0, 4);
        $d = PainelFinanceiro::dados($ano, true);
        $da = substr($ant, 0, 4) === substr($mes, 0, 4) ? $d : PainelFinanceiro::dados((int) substr($ant, 0, 4), true);
        $x = $d['meses'][$mes] ?? ['previsto' => 0, 'recebido' => 0];
        $y = $da['meses'][$ant] ?? ['previsto' => 0, 'recebido' => 0];
        return [
            'previsto' => $x['previsto'] / 100,
            'recebido' => $x['recebido'] / 100,
            'recebido_anterior' => $y['recebido'] / 100,
            'pct' => $x['previsto'] > 0 ? PainelTrafego::div($x['recebido'], $x['previsto'], 100) : null,
        ];
    }
}

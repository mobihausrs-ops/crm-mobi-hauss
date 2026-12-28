<?php
// Painel comercial (28/12/2026): visão da equipe de vendas, para o dia a dia e para a TV da loja.
// Escopo: o mesmo dos painéis (Acesso::escopoLeads): o gestor vê a equipe toda; vendedor e comercial só os próprios
// leads, a própria meta (metas.usuario_id) e nunca investimento, custos ou ROAS (não são calculados para eles).
// - Mês: vendas pela data da venda (filtro RelatorioMes), leads e atendimento do PainelAtendimento/PainelTrafego.
// - Agora: leads sem atendimento, tarefas atrasadas/hoje (Alertas, já no escopo) e o funil aberto neste momento
//   (oportunidades em etapa aberta, por etapa, com o valor dos orçamentos enviados). Não depende do mês escolhido.
// - Equipe (só gestor): por vendedor ativo, leads e tempo de resposta (leads criados no mês), vendas e faturamento
//   (pela data da venda no mês), funil aberto e tarefas atrasadas de agora.
declare(strict_types=1);

final class RelatorioComercial
{
    public static function dados(array $f): array
    {
        $gestor = Acesso::ehGestor();
        $t = PainelTrafego::dados($f);
        $a = PainelAtendimento::dados($f);
        $c = [];
        foreach ($t['cartoes'] as $x) {
            $c[$x['chave']] = $x;
        }
        foreach ($a['cartoes'] as $x) {
            $c['at_' . $x['chave']] = $x;
        }
        $meta = $gestor
            ? Db::linha('SELECT meta_vendas_qtd, meta_vendas_valor FROM metas WHERE mes = ? AND usuario_id IS NULL', [$f['mes']])
            : Db::linha('SELECT meta_vendas_qtd, meta_vendas_valor FROM metas WHERE mes = ? AND usuario_id = ?', [$f['mes'], (int) Auth::id()]);
        $metaValor = $meta && $meta['meta_vendas_valor'] !== null ? (float) $meta['meta_vendas_valor'] : null;
        $metaQtd = $meta && $meta['meta_vendas_qtd'] !== null ? (int) $meta['meta_vendas_qtd'] : null;
        $fat = (float) ($c['faturamento']['valor'] ?? 0);
        $vendas = (int) ($c['vendas']['valor'] ?? 0);
        $al = Alertas::resumo();
        $abertas = self::abertas();
        return [
            'gestor' => $gestor,
            'cartoes' => $c,
            'meta' => [
                'loja' => $gestor,
                'valor' => $metaValor, 'qtd' => $metaQtd,
                'pct_valor' => $metaValor ? PainelTrafego::div($fat, $metaValor, 100) : null,
                'pct_qtd' => $metaQtd ? PainelTrafego::div($vendas, $metaQtd, 100) : null,
                'falta_valor' => $metaValor !== null ? max(0.0, $metaValor - $fat) : null,
                'falta_qtd' => $metaQtd !== null ? max(0, $metaQtd - $vendas) : null,
                'dias_restantes' => $f['em_andamento'] ? $f['dias_mes'] - $f['dias_passados'] : 0,
            ],
            'agora' => [
                'sem_atendimento' => (int) $al['sem_atendimento'],
                'atrasadas' => (int) $al['atrasadas'],
                'hoje' => (int) $al['hoje'],
                'paradas' => (int) $al['paradas'],
                'abertas' => $abertas['total'],
                'em_negociacao' => $abertas['valor'],
                'com_orcamento' => $abertas['com_orcamento'],
            ],
            'funil_aberto' => $abertas['etapas'],
            'etapas' => $a['etapas'],
            'motivos' => array_slice($a['motivos']['perda'], 0, 5),
            'faixas' => $a['faixas'],
            'prazo' => $a['prazo'],
            'equipe' => $gestor ? self::equipe($f, (int) $a['prazo']) : [],
        ];
    }

    /** Oportunidades abertas agora (no escopo), por funil e etapa, com o valor dos orçamentos enviados. */
    private static function abertas(): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        $linhas = Db::todas(
            "SELECT f.nome AS funil, e.nome AS etapa, COUNT(*) AS n,
                    SUM(o.orcamento_enviado_em IS NOT NULL AND o.valor_orcamento IS NOT NULL) AS com_orcamento,
                    COALESCE(SUM(IF(o.orcamento_enviado_em IS NOT NULL, o.valor_orcamento, 0)), 0) AS valor
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN funis f ON f.id = o.funil_id
             WHERE e.tipo = 'aberta' AND o.excluido_em IS NULL AND o.is_teste = 0 AND f.ativo = 1 AND $esc
             GROUP BY f.id, f.ordem, f.nome, e.id, e.ordem, e.nome ORDER BY f.ordem, f.nome, e.ordem",
            $p
        );
        $etapas = [];
        $total = 0;
        $valor = 0.0;
        $comOrc = 0;
        foreach ($linhas as $l) {
            $etapas[] = ['funil' => (string) $l['funil'], 'etapa' => (string) $l['etapa'], 'n' => (int) $l['n'], 'valor' => round((float) $l['valor'], 2)];
            $total += (int) $l['n'];
            $valor += (float) $l['valor'];
            $comOrc += (int) $l['com_orcamento'];
        }
        return ['etapas' => $etapas, 'total' => $total, 'valor' => round($valor, 2), 'com_orcamento' => $comOrc];
    }

    /**
     * Equipe (só gestor; o relatório de gestão também usa). Por vendedor, no mês:
     * - leads criados no mês, tempo médio da 1ª resposta e % respondidos no prazo (pelos leads criados no mês);
     * - vendas e faturamento pela DATA DA VENDA no mês (a mesma regra da meta e dos cartões);
     * e de agora: oportunidades abertas, valor dos orçamentos enviados nelas e tarefas atrasadas.
     * Só usuários ativos que não são montadores e que têm algum número; ordem: faturamento, vendas, nome.
     */
    public static function equipe(array $f, int $prazo): array
    {
        [$ini, $fim] = Periodo::intervaloUtc($f['de'], $f['ate']);
        $base = 'o.excluido_em IS NULL AND o.is_teste = 0 AND o.vendedor_id IS NOT NULL';
        $leads = [];
        foreach (Db::todas(
            "SELECT o.vendedor_id AS u, COUNT(*) AS leads, SUM(o.primeira_resposta_min IS NOT NULL) AS respondidos,
                    AVG(o.primeira_resposta_min) AS media, SUM(o.primeira_resposta_min <= ?) AS no_prazo
             FROM oportunidades o WHERE $base AND o.criado_em >= ? AND o.criado_em < ? GROUP BY o.vendedor_id",
            [$prazo, $ini, $fim]
        ) as $l) {
            $leads[(int) $l['u']] = $l;
        }
        $vendas = [];
        foreach (Db::todas(
            "SELECT o.vendedor_id AS u, COUNT(*) AS n, SUM(o.valor_venda) AS v
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE $base AND e.tipo = 'ganho' AND o.data_venda BETWEEN ? AND ? AND o.cancelado_em IS NULL GROUP BY o.vendedor_id",
            [$f['de'], $f['ate']]
        ) as $l) {
            $vendas[(int) $l['u']] = ['n' => (int) $l['n'], 'v' => round((float) $l['v'], 2)];
        }
        $abertos = [];
        foreach (Db::todas(
            "SELECT o.vendedor_id AS u, COUNT(*) AS n, COALESCE(SUM(IF(o.orcamento_enviado_em IS NOT NULL, o.valor_orcamento, 0)), 0) AS v
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE $base AND e.tipo = 'aberta' GROUP BY o.vendedor_id"
        ) as $l) {
            $abertos[(int) $l['u']] = ['n' => (int) $l['n'], 'v' => round((float) $l['v'], 2)];
        }
        $atrasadas = [];
        foreach (Db::todas(
            'SELECT t.usuario_id AS u, COUNT(*) AS n FROM tarefas t LEFT JOIN oportunidades o ON o.id = t.oportunidade_id
             WHERE t.concluida_em IS NULL AND t.cancelada_em IS NULL AND t.vence_em < ?
               AND (t.oportunidade_id IS NULL OR o.excluido_em IS NULL) GROUP BY t.usuario_id',
            [agora_utc()]
        ) as $l) {
            $atrasadas[(int) $l['u']] = (int) $l['n'];
        }
        $r = [];
        foreach (Db::todas("SELECT id, nome FROM usuarios WHERE ativo = 1 AND perfil <> 'montador' ORDER BY nome") as $u) {
            $id = (int) $u['id'];
            $l = $leads[$id] ?? null;
            $nLeads = (int) ($l['leads'] ?? 0);
            $nVendas = $vendas[$id]['n'] ?? 0;
            $linha = [
                'nome' => (string) $u['nome'],
                'leads' => $nLeads,
                'vendas' => $nVendas,
                'faturamento' => $vendas[$id]['v'] ?? 0.0,
                'ticket' => $nVendas ? round(($vendas[$id]['v'] ?? 0) / $nVendas, 2) : null,
                'media' => $l && $l['media'] !== null ? (float) $l['media'] : null,
                'no_prazo' => $l ? PainelTrafego::div((int) $l['no_prazo'], (int) $l['respondidos'], 100) : null,
                'abertas' => $abertos[$id]['n'] ?? 0,
                'em_negociacao' => $abertos[$id]['v'] ?? 0.0,
                'atrasadas' => $atrasadas[$id] ?? 0,
            ];
            if ($linha['leads'] || $linha['vendas'] || $linha['abertas'] || $linha['atrasadas']) {
                $r[] = $linha;
            }
        }
        usort($r, static fn(array $x, array $y): int => [$y['faturamento'], $y['vendas'], $x['nome']] <=> [$x['faturamento'], $x['vendas'], $y['nome']]);
        return $r;
    }
}

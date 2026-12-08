<?php
// Início (Etapa 7): meta do mês com progresso, vendas do mês, ROAS do mês (só gestor) e conversas sem resposta.
// Vendas do mês = pela data da venda no mês atual (fuso da loja); leads de teste e canceladas fora.
declare(strict_types=1);

final class PainelInicio
{
    public static function dados(?string $hoje = null): array
    {
        $hoje ??= Periodo::hojeLocal();
        $mes = substr($hoje, 0, 7);
        $de = $mes . '-01';
        $fin = Acesso::podeVerFinanceiro();
        [$esc, $p] = Acesso::escopoLeads('o');
        $v = Db::linha(
            "SELECT COUNT(*) AS vendas, COALESCE(SUM(o.valor_venda), 0) AS valor,
                    COALESCE(SUM(IF(o.campanha_id IS NOT NULL, o.valor_venda, 0)), 0) AS valor_anuncio
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE e.tipo = 'ganho' AND o.data_venda BETWEEN ? AND ? AND o.cancelado_em IS NULL
               AND o.excluido_em IS NULL AND o.is_teste = 0 AND $esc",
            array_merge([$de, $hoje], $p)
        ) ?? ['vendas' => 0, 'valor' => 0, 'valor_anuncio' => 0];
        // Meta: o gestor vê a da loja; o vendedor vê só a própria (se existir), nunca a da loja contra as vendas dele
        $meta = Acesso::ehGestor()
            ? Db::linha('SELECT meta_vendas_qtd, meta_vendas_valor FROM metas WHERE mes = ? AND usuario_id IS NULL', [$mes])
            : Db::linha('SELECT meta_vendas_qtd, meta_vendas_valor FROM metas WHERE mes = ? AND usuario_id = ?', [$mes, (int) Auth::id()]);
        [$escC, $pc] = Acesso::escopoConversas('c');
        $semResposta = (int) Db::valor(
            "SELECT COUNT(*) FROM conversas c LEFT JOIN oportunidades o ON o.id = c.oportunidade_id
             WHERE c.aguardando_desde IS NOT NULL AND c.nao_lead_em IS NULL AND $escC
               AND (o.id IS NULL OR (o.excluido_em IS NULL AND o.is_teste = 0))",
            $pc
        );
        $r = [
            'mes' => $mes,
            'vendas' => (int) $v['vendas'],
            'valor' => (float) $v['valor'],
            'meta_qtd' => $meta && $meta['meta_vendas_qtd'] !== null ? (int) $meta['meta_vendas_qtd'] : null,
            'meta_valor' => $meta && $meta['meta_vendas_valor'] !== null ? (float) $meta['meta_vendas_valor'] : null,
            'sem_resposta' => $semResposta,
        ];
        $r['pct_qtd'] = $r['meta_qtd'] ? PainelTrafego::div($r['vendas'], $r['meta_qtd'], 100) : null;
        $r['pct_valor'] = $r['meta_valor'] ? PainelTrafego::div($r['valor'], $r['meta_valor'], 100) : null;
        if ($fin) {
            $inv = (float) Db::valor(
                "SELECT COALESCE(SUM(investimento), 0) FROM meta_insights_diarios WHERE nivel = 'anuncio' AND data BETWEEN ? AND ?",
                [$de, $hoje]
            );
            $r['investimento'] = $inv;
            $r['valor_anuncio'] = (float) $v['valor_anuncio'];
            $r['roas'] = PainelTrafego::div($r['valor_anuncio'], $inv);
        }
        return $r;
    }
}

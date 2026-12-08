<?php
// Etapa 9: painel de pós-venda. Só consultas agregadas; leads de teste e excluídos sempre fora; escopo do perfil
// (PainelFiltro::where usa Acesso::escopoLeads). Nenhum valor em reais (o vendedor não ganha nada financeiro novo).
// O que é "situação atual" (pedidos por status, assistências abertas, atrasos) não depende do período;
// o resto conta pelo momento do registro dentro do período (data local da loja).
declare(strict_types=1);

final class PainelPosVenda
{
    public static function dados(array $f): array
    {
        [$w, $p] = PainelFiltro::where($f);
        $hoje = Periodo::hojeLocal();
        $limite = (new DateTimeImmutable($hoje))->modify('+' . PedidoRepository::DIAS_ALERTA_PRAZO . ' days')->format('Y-m-d');

        // Pedidos por status (agora, sem os cancelados com a venda)
        $porStatus = array_fill_keys(array_keys(PedidoRepository::STATUS), 0);
        foreach (Db::todas(
            "SELECT pd.status, COUNT(*) AS n FROM pedidos pd JOIN oportunidades o ON o.id = pd.oportunidade_id
             WHERE pd.cancelado_em IS NULL AND $w GROUP BY pd.status",
            $p
        ) as $l) {
            $porStatus[$l['status']] = (int) $l['n'];
        }
        $atrasos = Db::linha(
            "SELECT SUM(pd.status IN ('contrato','em_producao','pronto') AND pd.prazo_entrega < ?) AS atrasados,
                    SUM(pd.status IN ('contrato','em_producao') AND pd.prazo_entrega BETWEEN ? AND ?) AS proximos
             FROM pedidos pd JOIN oportunidades o ON o.id = pd.oportunidade_id
             WHERE pd.cancelado_em IS NULL AND pd.prazo_entrega IS NOT NULL AND $w",
            array_merge([$hoje, $hoje, $limite], $p)
        );

        $a = self::periodo($f, $f['de'], $f['ate'], $w, $p);
        $b = self::periodo($f, $f['ant_de'], $f['ant_ate'], $w, $p);
        $abertas = (int) Db::valor(
            "SELECT COUNT(*) FROM assistencias a JOIN pedidos pd ON pd.id = a.pedido_id JOIN oportunidades o ON o.id = pd.oportunidade_id
             WHERE a.status <> 'resolvida' AND pd.cancelado_em IS NULL AND $w",
            $p
        );

        $pl = [PainelFormato::class, 'plural'];
        $c = [];
        $add = static function (string $k, string $rotulo, $va, $vb, string $fmt, bool $sobeBom, string $nota = '', bool $atual = false) use (&$c): void {
            $c[] = ['chave' => $k, 'rotulo' => $rotulo, 'valor' => $va, 'anterior' => $vb, 'formato' => $fmt, 'sobe_bom' => $sobeBom, 'nota' => $nota, 'atual' => $atual];
        };
        $add('no_prazo', 'Entregas no prazo', PainelTrafego::div($a['no_prazo'], $a['entregas_com_prazo'], 100), PainelTrafego::div($b['no_prazo'], $b['entregas_com_prazo'], 100), 'pct', true,
            PainelFormato::num($a['no_prazo']) . ' de ' . $pl($a['entregas_com_prazo'], 'entrega com prazo prometido', 'entregas com prazo prometido') . ' no período');
        $add('atrasados', 'Pedidos atrasados agora', (int) ($atrasos['atrasados'] ?? 0), null, 'int', false, 'prazo prometido passou e ainda não foi entregue', true);
        $add('proximos', 'Prazo em até ' . PedidoRepository::DIAS_ALERTA_PRAZO . ' dias sem Pronto', (int) ($atrasos['proximos'] ?? 0), null, 'int', false, 'ainda em Contrato ou Em produção', true);
        $add('assist_abertas', 'Assistências abertas', $abertas, null, 'int', false, 'abertas ou agendadas, ainda não resolvidas', true);
        $add('assist_tempo', 'Tempo médio de resolução', $a['resolucao_dias'], $b['resolucao_dias'], 'dias', false,
            $pl($a['resolvidas'], 'assistência resolvida', 'assistências resolvidas') . ' no período (da abertura até resolver)');
        $add('nps', 'NPS médio (0 a 10)', $a['nps'], $b['nps'], 'nps', true, $pl($a['nps_n'], 'nota registrada', 'notas registradas') . ' no período');
        $add('aval_pedidas', 'Avaliações no Google pedidas', $a['aval_pedidas'], $b['aval_pedidas'], 'int', true, 'pedidas no período');
        $add('aval_recebidas', 'Avaliações no Google recebidas', $a['aval_recebidas'], $b['aval_recebidas'], 'int', true,
            'recebidas no período' . ($a['aval_pedidas'] > 0 ? ' (' . PainelFormato::valor(PainelTrafego::div($a['aval_recebidas'], $a['aval_pedidas'], 100), 'pct') . ' das pedidas)' : ''));

        $status = [];
        foreach (PedidoRepository::STATUS as $k => $rot) {
            $status[] = ['chave' => $k, 'rotulo' => $rot, 'n' => $porStatus[$k]];
        }
        return ['cartoes' => $c, 'status' => $status, 'total_pedidos' => array_sum($porStatus)];
    }

    /** Números que dependem do período (datas locais de..até). */
    private static function periodo(array $f, string $de, string $ate, string $w, array $p): array
    {
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
        $e = Db::linha(
            "SELECT COUNT(*) AS n, SUM(pd.data_entrega <= pd.prazo_entrega) AS no_prazo
             FROM pedidos pd JOIN oportunidades o ON o.id = pd.oportunidade_id
             WHERE pd.cancelado_em IS NULL AND pd.prazo_entrega IS NOT NULL AND pd.data_entrega BETWEEN ? AND ? AND $w",
            array_merge([$de, $ate], $p)
        );
        $r = Db::linha(
            "SELECT COUNT(*) AS n, AVG(TIMESTAMPDIFF(MINUTE, a.aberta_em, a.resolvida_em)) / 1440 AS dias
             FROM assistencias a JOIN pedidos pd ON pd.id = a.pedido_id JOIN oportunidades o ON o.id = pd.oportunidade_id
             WHERE a.status = 'resolvida' AND pd.cancelado_em IS NULL AND a.resolvida_em >= ? AND a.resolvida_em < ? AND $w",
            array_merge([$ini, $fim], $p)
        );
        $n = Db::linha(
            "SELECT COUNT(*) AS n, AVG(pd.nps) AS media
             FROM pedidos pd JOIN oportunidades o ON o.id = pd.oportunidade_id
             WHERE pd.nps IS NOT NULL AND pd.cancelado_em IS NULL AND pd.nps_em >= ? AND pd.nps_em < ? AND $w",
            array_merge([$ini, $fim], $p)
        );
        $av = Db::linha(
            "SELECT SUM(pd.avaliacao_google_pedida = 1 AND pd.avaliacao_pedida_em >= ? AND pd.avaliacao_pedida_em < ?) AS pedidas,
                    SUM(pd.avaliacao_google_recebida = 1 AND pd.avaliacao_recebida_em >= ? AND pd.avaliacao_recebida_em < ?) AS recebidas
             FROM pedidos pd JOIN oportunidades o ON o.id = pd.oportunidade_id WHERE pd.cancelado_em IS NULL AND $w",
            array_merge([$ini, $fim, $ini, $fim], $p)
        );
        return [
            'entregas_com_prazo' => (int) ($e['n'] ?? 0), 'no_prazo' => (int) ($e['no_prazo'] ?? 0),
            'resolvidas' => (int) ($r['n'] ?? 0), 'resolucao_dias' => (int) ($r['n'] ?? 0) > 0 ? round((float) $r['dias'], 1) : null,
            'nps_n' => (int) ($n['n'] ?? 0), 'nps' => (int) ($n['n'] ?? 0) > 0 ? round((float) $n['media'], 1) : null,
            'aval_pedidas' => (int) ($av['pedidas'] ?? 0), 'aval_recebidas' => (int) ($av['recebidas'] ?? 0),
        ];
    }

    /**
     * Taxa de não comparecimento (painel de atendimento): compromissos com lead que começaram no período e foram
     * marcados "não compareceu", sobre os marcados realizado + não compareceu. Devolve [taxa|null, nao, total].
     */
    public static function naoComparecimento(array $f, string $de, string $ate): array
    {
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
        $l = Db::linha(
            "SELECT SUM(cp.status = 'nao_compareceu') AS nao, COUNT(*) AS total
             FROM compromissos cp JOIN oportunidades o ON o.id = cp.oportunidade_id
             WHERE cp.status IN ('realizado','nao_compareceu') AND cp.inicio >= ? AND cp.inicio < ? AND $w",
            array_merge([$ini, $fim], $p)
        );
        $nao = (int) ($l['nao'] ?? 0);
        $total = (int) ($l['total'] ?? 0);
        return [PainelTrafego::div($nao, $total, 100), $nao, $total];
    }
}

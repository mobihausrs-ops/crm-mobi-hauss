<?php
// Painel de atendimento (Etapa 7). Só consultas agregadas; leads de teste e excluídos sempre fora; escopo do perfil.
// Tempo da 1ª resposta = oportunidades.primeira_resposta_min (minutos dentro do horário comercial, Expediente),
// preenchido na hora da resposta (WhatsApp, anotação ou mudança de etapa) e completado pelo cron para os antigos.
declare(strict_types=1);

final class PainelAtendimento
{
    private const VENDA = "(e.tipo = 'ganho' AND o.data_venda IS NOT NULL AND o.cancelado_em IS NULL)";
    public const FAIXAS = ['1' => 'Até 10 min', '2' => '10 a 30 min', '3' => '30 min a 2 h', '4' => 'Mais de 2 h'];
    private const DIAS_SEMANA = ['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];

    public static function dados(array $f): array
    {
        $prazo = Automacoes::minutosAlerta();
        $a = self::resposta($f, $f['de'], $f['ate'], $prazo);
        $b = self::resposta($f, $f['ant_de'], $f['ant_ate'], $prazo);
        // Conversão lead → venda: sempre pela coorte do lead (vendas dos leads criados no período), nas duas leituras
        $coorteLead = ['coorte' => 'lead'] + $f;
        $ta = PainelTrafego::oport($coorteLead, $f['de'], $f['ate'], null)[''] ?? PainelTrafego::ZERO;
        $tb = PainelTrafego::oport($coorteLead, $f['ant_de'], $f['ant_ate'], null)[''] ?? PainelTrafego::ZERO;
        $pl = [PainelFormato::class, 'plural'];
        $fa = self::tempoFechar($f, $f['de'], $f['ate']);
        $fb = self::tempoFechar($f, $f['ant_de'], $f['ant_ate']);
        $c = [];
        $add = static function (string $k, string $rotulo, $va, $vb, string $fmt, bool $sobeBom, string $nota = '') use (&$c): void {
            $c[] = ['chave' => $k, 'rotulo' => $rotulo, 'valor' => $va, 'anterior' => $vb, 'formato' => $fmt, 'sobe_bom' => $sobeBom, 'nota' => $nota];
        };
        $add('resp_media', 'Tempo médio da 1ª resposta', $a['media'], $b['media'], 'min', false, 'em horário comercial; ' . $pl($a['respondidos'], 'lead respondido', 'leads respondidos'));
        $add('resp_mediana', 'Tempo mediano da 1ª resposta', $a['mediana'], $b['mediana'], 'min', false, 'metade dos leads foi respondida até este tempo');
        $add('sem_resposta', 'Conversas sem resposta agora', self::semRespostaAgora($f), null, 'int', false, 'agora (sem comparação com período)');
        $add('no_prazo', '% respondidas em até ' . $prazo . ' min', PainelTrafego::div($a['no_prazo'], $a['respondidos'], 100), PainelTrafego::div($b['no_prazo'], $b['respondidos'], 100), 'pct', true, PainelFormato::num($a['no_prazo']) . ' de ' . $pl($a['respondidos'], 'respondido', 'respondidos') . '; ' . PainelFormato::num($a['sem_resposta']) . ' ainda sem resposta');
        $add('alertas', 'Alertas "Lead sem atendimento"', self::alertas($f, $f['de'], $f['ate']), self::alertas($f, $f['ant_de'], $f['ant_ate']), 'int', false, 'leads que passaram de ' . $prazo . ' min sem resposta');
        $add('followups', 'Follow-ups atrasados', self::followupsAtrasados($f), null, 'int', false, 'agora (sem comparação com período)');
        $add('conversao', 'Conversão lead → venda', PainelTrafego::div($ta['vendas'], $ta['leads'], 100), PainelTrafego::div($tb['vendas'], $tb['leads'], 100), 'pct', true, $pl($ta['vendas'], 'venda', 'vendas') . ' de ' . $pl($ta['leads'], 'lead', 'leads') . ($f['coorte'] === 'venda' ? ' (sempre pela data do lead)' : ''));
        $add('fechar', 'Tempo médio até fechar', $fa['geral'], $fb['geral'], 'dias', false, self::notaFunis($fa['funis']));
        // Etapa 9: não comparecimento aos compromissos da agenda (com lead), pelo horário do compromisso
        [$nsa, $nsaNao, $nsaTotal] = PainelPosVenda::naoComparecimento($f, $f['de'], $f['ate']);
        [$nsb] = PainelPosVenda::naoComparecimento($f, $f['ant_de'], $f['ant_ate']);
        $add('nao_compareceu', 'Não comparecimento (agenda)', $nsa, $nsb, 'pct', false, PainelFormato::num($nsaNao) . ' de ' . $pl($nsaTotal, 'compromisso marcado', 'compromissos marcados') . ' (realizado ou não compareceu)');
        return [
            'cartoes' => $c,
            'prazo' => $prazo,
            'faixas' => self::faixas($f),
            'calor' => self::calor($f),
            'motivos' => [
                'perda' => self::motivos($f, 'perdido', 'motivo_perda_id'),
                'nao_qualificado' => self::motivos($f, 'nao_qualificado', 'motivo_nao_qualificado_id'),
            ],
            'etapas' => self::etapas($f),
            'vendedores' => self::vendedores($f, $prazo),
        ];
    }

    private static function notaFunis(array $funis): string
    {
        if (!$funis) {
            return 'da criação do lead até a data da venda';
        }
        $p = [];
        foreach ($funis as $x) {
            $p[] = $x['funil'] . ': ' . PainelFormato::valor($x['dias'], 'dias');
        }
        return implode(' · ', $p);
    }

    /** Média, mediana e quantos foram respondidos no prazo, dos leads criados no período. */
    private static function resposta(array $f, string $de, string $ate, int $prazo): array
    {
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
        $base = "FROM oportunidades o WHERE o.criado_em >= ? AND o.criado_em < ? AND $w";
        $pp = array_merge([$ini, $fim], $p);
        $r = Db::linha(
            "SELECT SUM(o.primeira_resposta_min IS NOT NULL) AS respondidos, AVG(o.primeira_resposta_min) AS media,
                    SUM(o.primeira_resposta_min <= ?) AS no_prazo, SUM(o.primeira_resposta_em IS NULL) AS sem_resposta $base",
            array_merge([$prazo], $pp)
        ) ?? [];
        $n = (int) ($r['respondidos'] ?? 0);
        $mediana = null;
        if ($n > 0) {
            // Mediana sem função específica do banco (funciona em MySQL e MariaDB): o valor do meio na ordem
            $qtd = $n % 2 === 1 ? 1 : 2;
            $offset = $n % 2 === 1 ? intdiv($n, 2) : $n / 2 - 1;
            $meio = Db::todas(
                "SELECT o.primeira_resposta_min AS m $base AND o.primeira_resposta_min IS NOT NULL ORDER BY o.primeira_resposta_min LIMIT $qtd OFFSET " . (int) $offset,
                $pp
            );
            $mediana = array_sum(array_map(static fn($x) => (int) $x['m'], $meio)) / max(1, count($meio));
        }
        return [
            'respondidos' => $n,
            'media' => $r['media'] === null ? null : (float) $r['media'],
            'mediana' => $mediana,
            'no_prazo' => (int) ($r['no_prazo'] ?? 0),
            'sem_resposta' => (int) ($r['sem_resposta'] ?? 0),
        ];
    }

    /** Conversas aguardando resposta agora (no escopo; sem leads de teste e sem "Não é lead"). */
    private static function semRespostaAgora(array $f): int
    {
        [$escC, $pc] = Acesso::escopoConversas('c');
        [$w, $p] = PainelFiltro::where($f);
        $filtrosLead = $f['funil'] !== null || $f['linha'] !== null || $f['origem'] !== null || $f['campanha'] !== null;
        return (int) Db::valor(
            "SELECT COUNT(*) FROM conversas c LEFT JOIN oportunidades o ON o.id = c.oportunidade_id
             WHERE c.aguardando_desde IS NOT NULL AND c.nao_lead_em IS NULL AND $escC
               AND " . ($filtrosLead ? "o.id IS NOT NULL AND $w" : "(o.id IS NULL OR (o.excluido_em IS NULL AND o.is_teste = 0))"),
            $filtrosLead ? array_merge($pc, $p) : $pc
        );
    }

    /** Alertas de "Lead sem atendimento" gerados no período: um por espera (a notificação é por usuário; conta uma vez). */
    private static function alertas(array $f, string $de, string $ate): int
    {
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
        return (int) Db::valor(
            "SELECT COUNT(DISTINCT SUBSTRING_INDEX(n.chave, ':', 3))
             FROM notificacoes n JOIN oportunidades o ON o.id = n.oportunidade_id
             WHERE n.tipo = 'sem_atendimento' AND n.criado_em >= ? AND n.criado_em < ? AND $w",
            array_merge([$ini, $fim], $p)
        );
    }

    private static function followupsAtrasados(array $f): int
    {
        // Mesma regra da tela de Tarefas (Acesso::escopoTarefas, Etapa 9): tarefa de lead segue o lead e o usuário
        // sempre conta as tarefas atribuídas a ele, mesmo em lead de outro vendedor (item 16)
        [$escT, $pt] = Acesso::escopoTarefas('t');
        [$w, $p] = PainelFiltro::where($f);
        $filtrosLead = $f['funil'] !== null || $f['linha'] !== null || $f['origem'] !== null || $f['campanha'] !== null;
        // O escopo de leads já está em $w; sem filtro de lead, vale só o escopo das tarefas
        $condO = $filtrosLead ? "o.id IS NOT NULL AND $w" : '(o.id IS NULL OR (o.excluido_em IS NULL AND o.is_teste = 0))';
        return (int) Db::valor(
            "SELECT COUNT(*) FROM tarefas t LEFT JOIN oportunidades o ON o.id = t.oportunidade_id
             WHERE t.tipo = 'follow_up' AND t.concluida_em IS NULL AND t.cancelada_em IS NULL AND t.vence_em < ? AND $escT AND $condO",
            array_merge([agora_utc()], $pt, $filtrosLead ? $p : [])
        );
    }

    /** Tempo médio (dias) da criação do lead até a data da venda, geral e por funil. */
    private static function tempoFechar(array $f, string $de, string $ate): array
    {
        [$w, $p] = PainelFiltro::where($f);
        $off = PainelFiltro::minutosFuso($de);
        if ($f['coorte'] === 'venda') {
            $cond = 'o.data_venda BETWEEN ? AND ?';
            $pp = [$de, $ate];
        } else {
            [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
            $cond = 'o.criado_em >= ? AND o.criado_em < ?';
            $pp = [$ini, $fim];
        }
        $v = self::VENDA;
        $linhas = Db::todas(
            "SELECT fu.nome AS funil, COUNT(*) AS n, SUM(GREATEST(0, DATEDIFF(o.data_venda, DATE(DATE_ADD(o.criado_em, INTERVAL $off MINUTE))))) AS dias
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN funis fu ON fu.id = o.funil_id
             WHERE $v AND $cond AND $w GROUP BY fu.id, fu.nome ORDER BY fu.ordem, fu.nome",
            array_merge($pp, $p)
        );
        $n = 0;
        $dias = 0;
        $funis = [];
        foreach ($linhas as $l) {
            $n += (int) $l['n'];
            $dias += (int) $l['dias'];
            $funis[] = ['funil' => (string) $l['funil'], 'vendas' => (int) $l['n'], 'dias' => PainelTrafego::div((int) $l['dias'], (int) $l['n'])];
        }
        return ['geral' => PainelTrafego::div($dias, $n), 'funis' => $funis];
    }

    /** Taxa de fechamento por faixa de tempo da 1ª resposta (leads criados no período e já respondidos). */
    private static function faixas(array $f): array
    {
        $calc = static function (string $de, string $ate) use ($f): array {
            [$w, $p] = PainelFiltro::where($f);
            [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
            $v = self::VENDA;
            $r = [];
            foreach (Db::todas(
                "SELECT CASE WHEN o.primeira_resposta_min <= 10 THEN '1' WHEN o.primeira_resposta_min <= 30 THEN '2'
                             WHEN o.primeira_resposta_min <= 120 THEN '3' ELSE '4' END AS faixa,
                        COUNT(*) AS leads, SUM($v) AS vendas
                 FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
                 WHERE o.criado_em >= ? AND o.criado_em < ? AND o.primeira_resposta_min IS NOT NULL AND $w
                 GROUP BY faixa",
                array_merge([$ini, $fim], $p)
            ) as $l) {
                $r[(string) $l['faixa']] = ['leads' => (int) $l['leads'], 'vendas' => (int) $l['vendas']];
            }
            return $r;
        };
        $a = $calc($f['de'], $f['ate']);
        $b = $calc($f['ant_de'], $f['ant_ate']);
        $saida = [];
        foreach (self::FAIXAS as $k => $rotulo) {
            $x = $a[$k] ?? ['leads' => 0, 'vendas' => 0];
            $y = $b[$k] ?? ['leads' => 0, 'vendas' => 0];
            $saida[] = [
                'faixa' => $rotulo, 'leads' => $x['leads'], 'vendas' => $x['vendas'], 'taxa' => PainelTrafego::div($x['vendas'], $x['leads'], 100),
                'taxa_anterior' => PainelTrafego::div($y['vendas'], $y['leads'], 100),
            ];
        }
        return $saida;
    }

    /** Mensagens recebidas do cliente por dia da semana × hora (horário da loja). */
    private static function calor(array $f): array
    {
        [$escC, $pc] = Acesso::escopoConversas('c');
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($f['de'], $f['ate']);
        $off = PainelFiltro::minutosFuso($f['de']);
        $filtrosLead = $f['funil'] !== null || $f['linha'] !== null || $f['origem'] !== null || $f['campanha'] !== null;
        $condO = $filtrosLead ? "o.id IS NOT NULL AND $w" : '(o.id IS NULL OR (o.excluido_em IS NULL AND o.is_teste = 0))';
        $grade = array_fill(0, 7, array_fill(0, 24, 0));
        $max = 0;
        $total = 0;
        foreach (Db::todas(
            "SELECT WEEKDAY(DATE_ADD(m.enviada_em, INTERVAL $off MINUTE)) AS d, HOUR(DATE_ADD(m.enviada_em, INTERVAL $off MINUTE)) AS h, COUNT(*) AS n
             FROM mensagens m JOIN conversas c ON c.id = m.conversa_id LEFT JOIN oportunidades o ON o.id = c.oportunidade_id
             WHERE m.direcao = 'entrada' AND m.enviada_em >= ? AND m.enviada_em < ? AND $escC AND $condO
             GROUP BY d, h",
            array_merge([$ini, $fim], $pc, $filtrosLead ? $p : [])
        ) as $l) {
            $n = (int) $l['n'];
            $grade[(int) $l['d']][(int) $l['h']] = $n;
            $max = max($max, $n);
            $total += $n;
        }
        $linhas = [];
        foreach (self::DIAS_SEMANA as $i => $nome) {
            $linhas[] = ['dia' => $nome, 'horas' => $grade[$i]];
        }
        return ['linhas' => $linhas, 'max' => $max, 'total' => $total];
    }

    /** Motivos de perda ou de não qualificação dos leads do período (atual e anterior). */
    private static function motivos(array $f, string $tipo, string $coluna): array
    {
        $calc = static function (string $de, string $ate) use ($f, $tipo, $coluna): array {
            [$w, $p] = PainelFiltro::where($f);
            [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
            $r = [];
            foreach (Db::todas(
                "SELECT COALESCE(l.valor, 'Sem motivo informado') AS motivo, COUNT(*) AS n
                 FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id LEFT JOIN listas l ON l.id = o.$coluna
                 WHERE e.tipo = ? AND o.criado_em >= ? AND o.criado_em < ? AND $w
                 GROUP BY motivo",
                array_merge([$tipo, $ini, $fim], $p)
            ) as $l) {
                $r[(string) $l['motivo']] = (int) $l['n'];
            }
            return $r;
        };
        $a = $calc($f['de'], $f['ate']);
        $b = $calc($f['ant_de'], $f['ant_ate']);
        $total = array_sum($a);
        $saida = [];
        foreach ($a as $motivo => $n) {
            $saida[] = ['motivo' => $motivo, 'n' => $n, 'pct' => PainelTrafego::div($n, $total, 100), 'anterior' => $b[$motivo] ?? 0];
        }
        usort($saida, static fn($x, $y) => [$y['n'], $x['motivo']] <=> [$x['n'], $y['motivo']]);
        return $saida;
    }

    /**
     * Conversão entre etapas (por funil) e tempo médio em cada etapa, a partir de historico_etapas.
     * Chegou à etapa = a maior etapa aberta/ganho por onde o lead passou tem ordem igual ou maior.
     * Tempo na etapa = da entrada até a mudança seguinte (só passagens já encerradas).
     */
    private static function etapas(array $f): array
    {
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($f['de'], $f['ate']);
        $alcance = [];
        foreach (Db::todas(
            "SELECT x.funil_id, x.maxordem, COUNT(*) AS n FROM (
                SELECT o.id, o.funil_id,
                       GREATEST(MAX(IF(ec.tipo IN ('aberta', 'ganho'), ec.ordem, -1)), COALESCE(MAX(eh.ordem), -1)) AS maxordem
                FROM oportunidades o
                JOIN etapas ec ON ec.id = o.etapa_id
                LEFT JOIN historico_etapas h ON h.oportunidade_id = o.id
                LEFT JOIN etapas eh ON eh.id = h.etapa_para AND eh.funil_id = o.funil_id AND eh.tipo IN ('aberta', 'ganho')
                WHERE o.criado_em >= ? AND o.criado_em < ? AND $w
                GROUP BY o.id, o.funil_id
             ) x GROUP BY x.funil_id, x.maxordem",
            array_merge([$ini, $fim], $p)
        ) as $l) {
            $alcance[(int) $l['funil_id']][(int) $l['maxordem']] = (int) $l['n'];
        }
        $tempo = [];
        foreach (Db::todas(
            "SELECT t.etapa_para, COUNT(*) AS n, AVG(TIMESTAMPDIFF(MINUTE, t.entrou, t.saiu)) AS minutos FROM (
                SELECT h.etapa_para, h.criado_em AS entrou,
                       LEAD(h.criado_em) OVER (PARTITION BY h.oportunidade_id ORDER BY h.criado_em, h.id) AS saiu
                FROM historico_etapas h JOIN oportunidades o ON o.id = h.oportunidade_id
                WHERE o.criado_em >= ? AND o.criado_em < ? AND $w
             ) t WHERE t.saiu IS NOT NULL GROUP BY t.etapa_para",
            array_merge([$ini, $fim], $p)
        ) as $l) {
            $tempo[(int) $l['etapa_para']] = ['n' => (int) $l['n'], 'minutos' => (float) $l['minutos']];
        }
        $funis = [];
        $sqlF = 'SELECT id, nome FROM funis WHERE ativo = 1' . ($f['funil'] !== null ? ' AND id = ?' : '') . ' ORDER BY ordem, nome';
        foreach (Db::todas($sqlF, $f['funil'] !== null ? [$f['funil']] : []) as $fu) {
            $fid = (int) $fu['id'];
            $etapas = Db::todas("SELECT id, nome, ordem, tipo FROM etapas WHERE funil_id = ? AND ativa = 1 AND tipo IN ('aberta', 'ganho') ORDER BY ordem, id", [$fid]);
            $linhas = [];
            $anterior = null;
            foreach ($etapas as $e) {
                $chegaram = 0;
                foreach ($alcance[$fid] ?? [] as $ordem => $n) {
                    if ($ordem >= (int) $e['ordem']) {
                        $chegaram += $n;
                    }
                }
                $t = $tempo[(int) $e['id']] ?? null;
                $linhas[] = [
                    'etapa' => (string) $e['nome'], 'tipo' => (string) $e['tipo'], 'chegaram' => $chegaram,
                    'taxa' => $anterior === null ? null : PainelTrafego::div($chegaram, $anterior, 100),
                    'dias' => $t && $e['tipo'] !== 'ganho' ? $t['minutos'] / 1440 : null,
                    'passagens' => $t['n'] ?? 0,
                ];
                $anterior = $chegaram;
            }
            $funis[] = ['funil' => (string) $fu['nome'], 'etapas' => $linhas];
        }
        return $funis;
    }

    /**
     * Bloco por vendedor: preparado, mas só aparece para o gestor e quando há mais de 1 usuário ativo
     * (na v1 existe um usuário só; o bloco fica oculto).
     */
    private static function vendedores(array $f, int $prazo): ?array
    {
        if (!Acesso::ehGestor() || (int) Db::valor('SELECT COUNT(*) FROM usuarios WHERE ativo = 1') < 2) {
            return null;
        }
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($f['de'], $f['ate']);
        $v = self::VENDA;
        $r = [];
        foreach (Db::todas(
            "SELECT COALESCE(u.nome, 'Sem vendedor') AS nome, COUNT(*) AS leads, SUM(o.primeira_resposta_min IS NOT NULL) AS respondidos,
                    AVG(o.primeira_resposta_min) AS media, SUM(o.primeira_resposta_min <= ?) AS no_prazo,
                    SUM($v) AS vendas, SUM(IF($v, o.valor_venda, 0)) AS faturamento
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id LEFT JOIN usuarios u ON u.id = o.vendedor_id
             WHERE o.criado_em >= ? AND o.criado_em < ? AND $w
             GROUP BY o.vendedor_id, u.nome ORDER BY leads DESC",
            array_merge([$prazo, $ini, $fim], $p)
        ) as $l) {
            $r[] = [
                'nome' => (string) $l['nome'], 'leads' => (int) $l['leads'],
                'media' => $l['media'] === null ? null : (float) $l['media'],
                'no_prazo' => PainelTrafego::div((int) $l['no_prazo'], (int) $l['respondidos'], 100),
                'vendas' => (int) $l['vendas'], 'faturamento' => round((float) $l['faturamento'], 2),
                'conversao' => PainelTrafego::div((int) $l['vendas'], (int) $l['leads'], 100),
            ];
        }
        return $r;
    }

    /**
     * Completa primeira_resposta_min das oportunidades respondidas por anotação ou mudança de etapa (antes da Etapa 7
     * só o WhatsApp gravava os minutos). Usado pelo cron, em lotes; cada linha é calculada uma vez e fica gravada.
     */
    public static function completarTemposResposta(int $limite = 500, ?int $id = null): int
    {
        $n = 0;
        foreach (Db::todas(
            'SELECT id, COALESCE(primeira_mensagem_em, criado_em) AS inicio, primeira_resposta_em FROM oportunidades
             WHERE primeira_resposta_em IS NOT NULL AND primeira_resposta_min IS NULL' . ($id !== null ? ' AND id = ?' : '') . '
             ORDER BY id LIMIT ' . max(1, min(5000, $limite)),
            $id !== null ? [$id] : []
        ) as $o) {
            $min = $o['primeira_resposta_em'] > $o['inicio'] ? Expediente::minutosEntre($o['inicio'], $o['primeira_resposta_em']) : 0;
            // atualizado_em = atualizado_em: não conta como alteração (a varredura da API de Conversões não reavalia por isso)
            $n += Db::q(
                'UPDATE oportunidades SET primeira_resposta_min = ?, atualizado_em = atualizado_em WHERE id = ? AND primeira_resposta_min IS NULL',
                [$min, (int) $o['id']]
            )->rowCount();
        }
        return $n;
    }

    /** Grava os minutos da 1ª resposta logo depois de ela ser marcada (anotação ou mudança de etapa). Nunca lança erro. */
    public static function completarUm(int $oportunidadeId): void
    {
        try {
            self::completarTemposResposta(1, $oportunidadeId);
        } catch (Throwable $e) {
            Log::erro('Falha ao gravar o tempo da 1ª resposta', ['oportunidade' => $oportunidadeId, 'msg' => $e->getMessage()]);
        }
    }
}

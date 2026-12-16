<?php
// Painel de tráfego (Etapa 7): quanto custa cada venda, por anúncio.
// Regras:
// - Só consultas agregadas (SUM/COUNT/GROUP BY); o PHP só junta grupos já somados (nunca percorre leads).
// - Leads de teste (is_teste), excluídos e vendas canceladas sempre fora.
// - Venda = etapa do tipo ganho, com data_venda e sem cancelado_em. A venda conta para a campanha/anúncio da oportunidade.
// - Coorte "lead" (padrão): tudo é dos leads criados no período (vendas desses leads, em qualquer data).
//   Coorte "venda": vendas pela data_venda e orçamentos pela data do envio; leads e qualificados seguem pela criação.
// - Custos e ROAS usam só o que veio de anúncio (oportunidade com campanha): investimento ÷ vendas de anúncio etc.
// - Investimento só é calculado para quem pode ver o financeiro (Acesso::podeVerFinanceiro).
// - Funil e taxas de passagem: SEMPRE pela coorte do lead (leads criados no período e até onde chegaram), nas duas
//   leituras; assim uma etapa nunca soma vendas/orçamentos de leads que não estão na etapa anterior. A taxa
//   conversas (Meta) → leads compara fontes diferentes: acima de 100% (ou com filtro de funil/origem) mostra "—".
//   Entre etapas da mesma coorte, passagem acima de 100% (lead que pulou etapa) também mostra "—" com nota.
// - Filtro de funil ou de origem: o investimento (Meta) não tem esse filtro, então custos e ROAS ficam "—"
//   (cartões, tabela por campanha, por linha e CSV); o investimento continua aparecendo como total sem o filtro.
declare(strict_types=1);

final class PainelTrafego
{
    private const VENDA = "(e.tipo = 'ganho' AND o.data_venda IS NOT NULL AND o.cancelado_em IS NULL)";
    private const ANUNCIO = '(o.campanha_id IS NOT NULL)';

    public const ZERO = [
        'leads' => 0, 'qualificados' => 0, 'leads_anuncio' => 0, 'qualificados_anuncio' => 0,
        'orcamentos' => 0, 'orcamentos_anuncio' => 0, 'vendas' => 0, 'faturamento' => 0.0,
        'vendas_anuncio' => 0, 'faturamento_anuncio' => 0.0, 'presenciais_anuncio' => 0,
    ];

    /** Todos os números do painel para os filtros (já validados). */
    public static function dados(array $f): array
    {
        $fin = Acesso::podeVerFinanceiro();
        $semCusto = $fin && self::filtroSemInvestimento($f);
        $atual = self::totais($f, $f['de'], $f['ate'], $fin);
        $anterior = self::totais($f, $f['ant_de'], $f['ant_ate'], $fin);
        $metaRoas = self::metaRoas();
        // Funil sempre pela coorte do lead (na leitura "por data do lead" já é o $atual)
        $coorte = $f['coorte'] === 'venda' ? (self::oport(['coorte' => 'lead'] + $f, $f['de'], $f['ate'], null)[''] ?? self::ZERO) : $atual;
        if ($fin) {
            $coorte['conversas'] = $atual['conversas'];
        }
        return [
            'financeiro' => $fin,
            'sem_custo' => $semCusto,
            'cartoes' => self::cartoes($atual, $anterior, $fin, $semCusto),
            'funil' => self::funil($coorte, $fin, $semCusto),
            'campanhas' => self::campanhas($f, $fin, $metaRoas, $semCusto),
            'diario' => self::diario($f, $fin),
            'linhas' => self::linhas($f, $fin, $semCusto),
            'qualidade' => [
                'leads' => $atual['leads'],
                'sem_origem' => $atual['leads'] - $atual['leads_anuncio'],
                'pct' => self::div($atual['leads'] - $atual['leads_anuncio'], $atual['leads'], 100),
            ],
            'meta_roas' => $fin ? $metaRoas : null,
        ];
    }

    /** Filtro que o investimento da Meta não acompanha (funil e origem só existem no CRM). */
    public static function filtroSemInvestimento(array $f): bool
    {
        return $f['funil'] !== null || $f['origem'] !== null;
    }

    public static function metaRoas(): ?float
    {
        $v = (string) ConfiguracaoRepository::get('painel_meta_roas', '');
        return $v !== '' && is_numeric($v) && (float) $v > 0 ? (float) $v : null;
    }

    /** Divisão segura: null quando o divisor é zero (a tela mostra "—"). */
    public static function div(float|int|null $a, float|int|null $b, float $mult = 1.0): ?float
    {
        if ($a === null || $b === null || (float) $b == 0.0) {
            return null;
        }
        return (float) $a / (float) $b * $mult;
    }

    // ------------------------------------------------------------------ consultas

    /** Totais de um período: oportunidades + investimento + mensagens cobradas do WhatsApp. */
    public static function totais(array $f, string $de, string $ate, bool $fin): array
    {
        $t = self::oport($f, $de, $ate, null)[''] ?? self::ZERO;
        if ($fin) {
            $i = self::investimento($f, $de, $ate, null)[''] ?? ['investimento' => 0.0, 'conversas' => 0];
            $t['investimento'] = (float) $i['investimento'];
            $t['conversas'] = (int) $i['conversas'];
            [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
            // Mensagem cobrada = a Meta informou pricing "regular" no status (Etapa 4). Conta da loja inteira.
            $t['whatsapp_cobradas'] = (int) Db::valor(
                "SELECT COUNT(*) FROM mensagens WHERE pricing_tipo = 'regular' AND criado_em >= ? AND criado_em < ? AND direcao = 'saida'",
                [$ini, $fim]
            );
        }
        return $t;
    }

    /**
     * Números das oportunidades agrupados: $grupo null (total), 'anuncio' (campanha|conjunto|anúncio) ou 'dia' (data local).
     * Cada número vem de uma única consulta (por data do lead, da venda ou do orçamento), então os grupos não se somam.
     * @return array<string, array>
     */
    public static function oport(array $f, string $de, string $ate, ?string $grupo): array
    {
        [$w, $p] = PainelFiltro::where($f);
        [$ini, $fim] = Periodo::intervaloUtc($de, $ate);
        $off = PainelFiltro::minutosFuso($de);
        $v = self::VENDA;
        $a = self::ANUNCIO;
        $selOrc = "SUM(o.orcamento_enviado_em IS NOT NULL) AS orcamentos, SUM(o.orcamento_enviado_em IS NOT NULL AND $a) AS orcamentos_anuncio";
        $selVenda = "SUM($v) AS vendas, SUM(IF($v, o.valor_venda, 0)) AS faturamento, SUM($v AND $a) AS vendas_anuncio,
                     SUM(IF($v AND $a, o.valor_venda, 0)) AS faturamento_anuncio, SUM($v AND $a AND o.venda_presencial = 1) AS presenciais_anuncio";
        $selLead = "COUNT(*) AS leads, SUM(o.qualificado = 1) AS qualificados, SUM($a) AS leads_anuncio, SUM(o.qualificado = 1 AND $a) AS qualificados_anuncio";
        $diaCriado = "DATE(DATE_ADD(o.criado_em, INTERVAL $off MINUTE))";
        $partes = [];
        if ($f['coorte'] === 'venda') {
            $partes[] = [$selLead, 'o.criado_em >= ? AND o.criado_em < ?', [$ini, $fim], $diaCriado];
            $partes[] = [$selVenda, 'o.data_venda BETWEEN ? AND ?', [$de, $ate], 'o.data_venda'];
            $partes[] = [$selOrc, 'o.orcamento_enviado_em >= ? AND o.orcamento_enviado_em < ?', [$ini, $fim], "DATE(DATE_ADD(o.orcamento_enviado_em, INTERVAL $off MINUTE))"];
        } else {
            $partes[] = ["$selLead, $selOrc, $selVenda", 'o.criado_em >= ? AND o.criado_em < ?', [$ini, $fim], $diaCriado];
        }
        $r = [];
        foreach ($partes as [$sel, $cond, $pp, $dia]) {
            $g = match ($grupo) {
                'anuncio' => "CONCAT_WS('|', COALESCE(o.campanha_id, ''), COALESCE(o.conjunto_id, ''), COALESCE(o.anuncio_id, ''))",
                'dia' => $dia,
                default => "''",
            };
            $linhas = Db::todas(
                "SELECT $g AS g, $sel FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
                 WHERE $cond AND $w GROUP BY g",
                array_merge($pp, $p)
            );
            foreach ($linhas as $l) {
                $k = (string) $l['g'];
                $r[$k] ??= self::ZERO;
                foreach ($l as $campo => $valor) {
                    if ($campo === 'g') {
                        continue;
                    }
                    $r[$k][$campo] = in_array($campo, ['faturamento', 'faturamento_anuncio'], true) ? (float) $valor : (int) $valor;
                }
            }
        }
        return $r;
    }

    /**
     * Investimento e conversas (Meta) no nível anúncio, agrupados: null, 'anuncio', 'dia' ou 'linha'.
     * A linha do anúncio é a do anúncio, senão a do conjunto, senão a da campanha (mesma regra da Etapa 5).
     */
    public static function investimento(array $f, string $de, string $ate, ?string $grupo): array
    {
        $linhaExpr = 'COALESCE(an.linha_id, cj.linha_id, cp.linha_id)';
        $camp = 'COALESCE(an.campanha_id, i.campanha_id)';
        $g = match ($grupo) {
            'anuncio' => "CONCAT_WS('|', COALESCE($camp, ''), COALESCE(an.conjunto_id, i.conjunto_id, ''), i.objeto_id)",
            'dia' => 'i.data',
            'linha' => "COALESCE($linhaExpr, 0)",
            default => "''",
        };
        $w = ["i.nivel = 'anuncio'", 'i.data BETWEEN ? AND ?'];
        $p = [$de, $ate];
        if ($f['linha'] !== null) {
            $w[] = "$linhaExpr = ?";
            $p[] = $f['linha'];
        }
        if ($f['campanha'] !== null) {
            $w[] = "$camp = ?";
            $p[] = $f['campanha'];
        }
        $r = [];
        foreach (Db::todas(
            "SELECT $g AS g, SUM(i.investimento) AS investimento, SUM(i.conversas_iniciadas) AS conversas
             FROM meta_insights_diarios i
             LEFT JOIN meta_anuncios an ON an.id = i.objeto_id
             LEFT JOIN meta_conjuntos cj ON cj.id = COALESCE(an.conjunto_id, i.conjunto_id)
             LEFT JOIN meta_campanhas cp ON cp.id = $camp
             WHERE " . implode(' AND ', $w) . ' GROUP BY g',
            $p
        ) as $l) {
            $r[(string) $l['g']] = ['investimento' => (float) $l['investimento'], 'conversas' => (int) $l['conversas']];
        }
        return $r;
    }

    // ------------------------------------------------------------------ montagem

    /** Indicadores derivados de um conjunto de números (custos e ROAS só com $fin; "—" com $semCusto). */
    public static function derivados(array $t, bool $fin, bool $semCusto = false): array
    {
        $d = [
            'pct_qualificados' => self::div($t['qualificados'], $t['leads'], 100),
            'ticket' => self::div($t['faturamento'], $t['vendas']),
        ];
        if ($fin) {
            $inv = $semCusto ? null : ($t['investimento'] ?? 0.0);
            $d += [
                'custo_qualificado' => self::div($inv, $t['qualificados_anuncio']),
                'custo_orcamento' => self::div($inv, $t['orcamentos_anuncio']),
                'custo_venda' => self::div($inv, $t['vendas_anuncio']),
                'roas' => $inv === null ? null : self::div($t['faturamento_anuncio'], $inv),
            ];
        }
        return $d;
    }

    /** Cartões com o valor atual, o anterior e se subir é bom. Formatos: moeda, int, pct, roas, msgs. */
    private static function cartoes(array $a, array $b, bool $fin, bool $semCusto = false): array
    {
        $da = self::derivados($a, $fin, $semCusto);
        $db = self::derivados($b, $fin, $semCusto);
        $pl = [PainelFormato::class, 'plural'];
        $semFiltro = 'sem valor: o investimento não tem o filtro de funil ou origem';
        $c = [];
        $add = static function (string $k, string $rotulo, $va, $vb, string $fmt, bool $sobeBom, string $nota = '') use (&$c): void {
            $c[] = ['chave' => $k, 'rotulo' => $rotulo, 'valor' => $va, 'anterior' => $vb, 'formato' => $fmt, 'sobe_bom' => $sobeBom, 'nota' => $nota];
        };
        if ($fin) {
            $add('investimento', 'Investimento', $a['investimento'], $b['investimento'], 'moeda', false, $semCusto ? 'total da Meta, sem o filtro de funil ou origem' : 'Meta Ads, nível anúncio');
            $add('conversas', 'Conversas (Meta)', $a['conversas'], $b['conversas'], 'int', true, $semCusto ? 'total da Meta, sem o filtro de funil ou origem' : 'conversas iniciadas informadas pela Meta');
        }
        $add('leads', 'Leads no CRM', $a['leads'], $b['leads'], 'int', true, PainelFormato::num($a['leads_anuncio']) . ' de anúncio');
        $add('pct_qualificados', '% qualificados', $da['pct_qualificados'], $db['pct_qualificados'], 'pct', true, $pl($a['qualificados'], 'qualificado', 'qualificados'));
        if ($fin) {
            $add('custo_qualificado', 'Custo por lead qualificado', $da['custo_qualificado'], $db['custo_qualificado'], 'moeda', false, $semCusto ? $semFiltro : 'investimento ÷ ' . $pl($a['qualificados_anuncio'], 'qualificado de anúncio', 'qualificados de anúncio'));
        }
        $add('orcamentos', 'Orçamentos', $a['orcamentos'], $b['orcamentos'], 'int', true, PainelFormato::num($a['orcamentos_anuncio']) . ' de anúncio');
        if ($fin) {
            $add('custo_orcamento', 'Custo por orçamento', $da['custo_orcamento'], $db['custo_orcamento'], 'moeda', false, $semCusto ? $semFiltro : 'investimento ÷ ' . $pl($a['orcamentos_anuncio'], 'orçamento de anúncio', 'orçamentos de anúncio'));
        }
        $add('vendas', 'Vendas', $a['vendas'], $b['vendas'], 'int', true, PainelFormato::num($a['vendas_anuncio']) . ' de anúncio');
        if ($fin) {
            $add('custo_venda', 'Custo por venda', $da['custo_venda'], $db['custo_venda'], 'moeda', false, $semCusto ? $semFiltro : 'investimento ÷ ' . $pl($a['vendas_anuncio'], 'venda de anúncio', 'vendas de anúncio'));
        }
        $add('faturamento', 'Faturamento', $a['faturamento'], $b['faturamento'], 'moeda', true, 'de anúncio: ' . PainelFormato::valor($a['faturamento_anuncio'], 'moeda'));
        $add('ticket', 'Ticket médio', $da['ticket'], $db['ticket'], 'moeda', true, 'faturamento ÷ vendas');
        if ($fin) {
            $add('roas', 'ROAS', $da['roas'], $db['roas'], 'roas', true, $semCusto ? $semFiltro : 'faturamento de anúncio ÷ investimento');
            $add('whatsapp', 'Custo do WhatsApp', $a['whatsapp_cobradas'], $b['whatsapp_cobradas'], 'msgs', false, self::notaWhatsapp($a['whatsapp_cobradas']));
        }
        $add('presenciais', 'Vendas presenciais de anúncio', $a['presenciais_anuncio'], $b['presenciais_anuncio'], 'int', true, 'fechadas na loja, com origem de anúncio');
        return $c;
    }

    private static function notaWhatsapp(int $n): string
    {
        $preco = (string) ConfiguracaoRepository::get('painel_whatsapp_preco_msg', '');
        if ($preco !== '' && is_numeric($preco) && (float) $preco > 0) {
            return 'mensagens cobradas pela Meta; estimativa ' . PainelFormato::valor($n * (float) $preco, 'moeda');
        }
        return 'mensagens cobradas pela Meta (preço por mensagem não configurado)';
    }

    /**
     * Funil visual: do anúncio até a venda (gestor) ou dos leads até a venda (vendedor, sem dados da Meta).
     * $a = números da coorte do lead (leads criados no período). "Conversas (Meta)" vem de outra fonte: a taxa
     * conversas → leads vira "—" quando passa de 100% ("fontes diferentes") ou com filtro de funil/origem.
     */
    private static function funil(array $a, bool $fin, bool $semCusto = false): array
    {
        $etapas = $fin
            ? [['Conversas (Meta)', $a['conversas']], ['Leads de anúncio', $a['leads_anuncio']], ['Qualificados', $a['qualificados_anuncio']], ['Orçamentos', $a['orcamentos_anuncio']], ['Vendas', $a['vendas_anuncio']]]
            : [['Leads', $a['leads']], ['Qualificados', $a['qualificados']], ['Orçamentos', $a['orcamentos']], ['Vendas', $a['vendas']]];
        $r = [];
        foreach ($etapas as $i => [$rotulo, $n]) {
            $taxa = $i === 0 ? null : self::div($n, $etapas[$i - 1][1], 100);
            $nota = '';
            if ($fin && $i === 1) {
                if ($semCusto) {
                    $taxa = null;
                    $nota = 'conversas sem o filtro de funil ou origem';
                } elseif ($taxa !== null && $taxa > 100) {
                    $taxa = null;
                    $nota = 'fontes diferentes';
                }
            } elseif ($taxa !== null && $taxa > 100) {
                // Mesma coorte, mas o lead pode pular etapa (ex.: venda presencial sem orçamento): taxa acima de 100% engana
                $taxa = null;
                $nota = 'nem todo lead passa por todas as etapas';
            }
            $r[] = ['rotulo' => $rotulo, 'n' => (int) $n, 'taxa' => $taxa, 'nota' => $nota];
        }
        return $r;
    }

    /** Tabela campanha > conjunto > anúncio, com linha "Sem campanha" e total. */
    private static function campanhas(array $f, bool $fin, ?float $metaRoas, bool $semCusto = false): array
    {
        $op = self::oport($f, $f['de'], $f['ate'], 'anuncio');
        $iv = $fin ? self::investimento($f, $f['de'], $f['ate'], 'anuncio') : [];
        $arvore = [];
        $soma = static function (array &$no, array $op, array $iv): void {
            foreach ($op as $k => $v) {
                $no[$k] = ($no[$k] ?? 0) + $v;
            }
            foreach ($iv as $k => $v) {
                $no[$k] = ($no[$k] ?? 0) + $v;
            }
        };
        $vazioNo = self::ZERO + ['investimento' => 0.0, 'conversas' => 0, 'filhos' => []];
        foreach (array_unique(array_merge(array_keys($op), array_keys($iv))) as $chave) {
            [$c, $j, $an] = array_pad(explode('|', (string) $chave, 3), 3, '');
            $o = $op[$chave] ?? [];
            $i = $iv[$chave] ?? [];
            $arvore[$c] ??= $vazioNo;
            $soma($arvore[$c], $o, $i);
            if ($c === '') {
                continue; // sem campanha: sem conjunto/anúncio
            }
            $arvore[$c]['filhos'][$j] ??= $vazioNo;
            $soma($arvore[$c]['filhos'][$j], $o, $i);
            $arvore[$c]['filhos'][$j]['filhos'][$an] ??= $vazioNo;
            $soma($arvore[$c]['filhos'][$j]['filhos'][$an], $o, $i);
        }
        $nomes = ['campanha' => [], 'conjunto' => [], 'anuncio' => []];
        foreach (['campanha' => 'meta_campanhas', 'conjunto' => 'meta_conjuntos', 'anuncio' => 'meta_anuncios'] as $n => $tab) {
            foreach (Db::todas("SELECT id, nome FROM $tab") as $l) {
                $nomes[$n][(string) $l['id']] = (string) $l['nome'];
            }
        }
        $total = $vazioNo;
        $linhas = [];
        $fmt = static function (array $no, string $nivel, string $id, string $nome) use ($fin, $metaRoas, $semCusto): array {
            $d = self::derivados($no, $fin, $semCusto);
            $r = [
                'nivel' => $nivel, 'id' => $id, 'nome' => $nome,
                'leads' => (int) $no['leads'], 'qualificados' => (int) $no['qualificados'], 'orcamentos' => (int) $no['orcamentos'],
                'vendas' => (int) $no['vendas'], 'faturamento' => round((float) $no['faturamento'], 2),
            ];
            if ($fin) {
                $r += [
                    'investimento' => round((float) $no['investimento'], 2), 'conversas' => (int) $no['conversas'],
                    'custo_qualificado' => $d['custo_qualificado'], 'custo_venda' => $d['custo_venda'], 'roas' => $d['roas'],
                    'roas_meta' => $metaRoas === null || $d['roas'] === null ? null : ($d['roas'] >= $metaRoas ? 'acima' : 'abaixo'),
                ];
            }
            return $r;
        };
        foreach ($arvore as $c => $no) {
            foreach (self::ZERO + ['investimento' => 0, 'conversas' => 0] as $k => $_) {
                $total[$k] += $no[$k];
            }
            if ($c === '') {
                $linha = $fmt($no, 'campanha', '', 'Sem campanha (orgânico ou sem origem de anúncio)');
                $linha['filhos'] = [];
                $linhas[] = $linha;
                continue;
            }
            $linha = $fmt($no, 'campanha', (string) $c, $nomes['campanha'][$c] ?? 'Campanha ' . $c . ' (fora do cadastro)');
            $linha['filhos'] = [];
            foreach ($no['filhos'] as $j => $nj) {
                $lj = $fmt($nj, 'conjunto', (string) $j, $j === '' ? 'Sem conjunto identificado' : ($nomes['conjunto'][$j] ?? 'Conjunto ' . $j));
                $lj['filhos'] = [];
                foreach ($nj['filhos'] as $an => $na) {
                    $lj['filhos'][] = $fmt($na, 'anuncio', (string) $an, $an === '' ? 'Sem anúncio identificado' : ($nomes['anuncio'][$an] ?? 'Anúncio ' . $an));
                }
                $linha['filhos'][] = $lj;
            }
            $linhas[] = $linha;
        }
        // Ordem inicial: maior investimento (gestor) ou mais vendas; "Sem campanha" por último
        usort($linhas, static function ($x, $y) use ($fin) {
            if (($x['id'] === '') !== ($y['id'] === '')) {
                return $x['id'] === '' ? 1 : -1;
            }
            $k = $fin ? 'investimento' : 'vendas';
            return [$y[$k], $y['leads']] <=> [$x[$k], $x['leads']];
        });
        return ['linhas' => $linhas, 'total' => $fmt($total, 'total', '', 'Total')];
    }

    /** Série diária: investimento (gestor), leads qualificados e vendas, um ponto por dia do período. */
    private static function diario(array $f, bool $fin): array
    {
        $op = self::oport($f, $f['de'], $f['ate'], 'dia');
        $iv = $fin ? self::investimento($f, $f['de'], $f['ate'], 'dia') : [];
        $r = [];
        $d = new DateTimeImmutable($f['de']);
        $fim = new DateTimeImmutable($f['ate']);
        for ($i = 0; $d <= $fim && $i < PainelFiltro::MAX_DIAS; $i++, $d = $d->modify('+1 day')) {
            $k = $d->format('Y-m-d');
            $x = ['dia' => $k, 'qualificados' => $op[$k]['qualificados'] ?? 0, 'vendas' => $op[$k]['vendas'] ?? 0];
            if ($fin) {
                $x['investimento'] = round($iv[$k]['investimento'] ?? 0.0, 2);
            }
            $r[] = $x;
        }
        return $r;
    }

    /**
     * Por linha de produto. Venda com ambientes de valor: o valor da venda é repartido pelas linhas dos ambientes,
     * na proporção do valor de cada ambiente. Venda sem ambiente com valor: vai inteira para a linha principal.
     * "Vendas" = vendas que têm a linha (uma venda com cozinha e quarto conta nas duas; o total não é a soma).
     * Margem (16/12/2026, decisão da usuária: a loja calcula a margem por segmento): cada venda de anúncio usa a margem
     * do tipo de produto do lead (sob medida, modulado, série); sem margem no tipo, a da linha. A margem da linha no
     * painel é a média ponderada pelo faturamento de anúncio; se parte dele não tem margem nenhuma, fica "—".
     */
    private static function linhas(array $f, bool $fin, bool $semCusto = false): array
    {
        [$w, $p] = PainelFiltro::where($f);
        $v = self::VENDA;
        if ($f['coorte'] === 'venda') {
            $cond = 'o.data_venda BETWEEN ? AND ?';
            $pp = [$f['de'], $f['ate']];
        } else {
            [$ini, $fim] = Periodo::intervaloUtc($f['de'], $f['ate']);
            $cond = 'o.criado_em >= ? AND o.criado_em < ?';
            $pp = [$ini, $fim];
        }
        $r = [];
        $somar = static function (array $l) use (&$r): void {
            $k = (string) (int) $l['g'];
            $r[$k] ??= ['vendas' => 0, 'faturamento' => 0.0, 'vendas_anuncio' => 0, 'faturamento_anuncio' => 0.0, 'lucro_anuncio' => 0.0, 'sem_margem' => 0.0];
            $r[$k]['vendas'] += (int) $l['vendas'];
            $r[$k]['faturamento'] += (float) $l['faturamento'];
            $r[$k]['vendas_anuncio'] += (int) $l['vendas_anuncio'];
            $r[$k]['faturamento_anuncio'] += (float) $l['faturamento_anuncio'];
            $r[$k]['lucro_anuncio'] += (float) $l['lucro_anuncio'];
            $r[$k]['sem_margem'] += (float) $l['sem_margem'];
        };
        // Com ambientes de valor: rateio pela proporção do valor de cada ambiente
        foreach (Db::todas(
            "SELECT COALESCE(a.linha_id, 0) AS g, COUNT(DISTINCT o.id) AS vendas,
                    SUM(o.valor_venda * a.valor / t.soma) AS faturamento,
                    COUNT(DISTINCT IF(o.campanha_id IS NOT NULL, o.id, NULL)) AS vendas_anuncio,
                    SUM(IF(o.campanha_id IS NOT NULL, o.valor_venda * a.valor / t.soma, 0)) AS faturamento_anuncio,
                    SUM(IF(o.campanha_id IS NOT NULL, o.valor_venda * a.valor / t.soma * COALESCE(tp.margem_percentual, ml.margem_percentual, 0) / 100, 0)) AS lucro_anuncio,
                    SUM(IF(o.campanha_id IS NOT NULL AND COALESCE(tp.margem_percentual, ml.margem_percentual) IS NULL, o.valor_venda * a.valor / t.soma, 0)) AS sem_margem
             FROM oportunidades o
             JOIN etapas e ON e.id = o.etapa_id
             JOIN (SELECT oportunidade_id, SUM(valor) AS soma FROM oportunidade_ambientes WHERE valor > 0 GROUP BY oportunidade_id) t ON t.oportunidade_id = o.id
             JOIN oportunidade_ambientes a ON a.oportunidade_id = o.id AND a.valor > 0
             LEFT JOIN listas tp ON tp.id = o.tipo_produto_id
             LEFT JOIN listas ml ON ml.id = a.linha_id
             WHERE $v AND $cond AND $w
             GROUP BY g",
            array_merge($pp, $p)
        ) as $l) {
            $somar($l);
        }
        // Sem ambiente com valor: inteira na linha principal
        foreach (Db::todas(
            "SELECT COALESCE(o.linha_principal_id, 0) AS g, COUNT(*) AS vendas, SUM(o.valor_venda) AS faturamento,
                    SUM(o.campanha_id IS NOT NULL) AS vendas_anuncio, SUM(IF(o.campanha_id IS NOT NULL, o.valor_venda, 0)) AS faturamento_anuncio,
                    SUM(IF(o.campanha_id IS NOT NULL, o.valor_venda * COALESCE(tp.margem_percentual, ml.margem_percentual, 0) / 100, 0)) AS lucro_anuncio,
                    SUM(IF(o.campanha_id IS NOT NULL AND COALESCE(tp.margem_percentual, ml.margem_percentual) IS NULL, o.valor_venda, 0)) AS sem_margem
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             LEFT JOIN listas tp ON tp.id = o.tipo_produto_id
             LEFT JOIN listas ml ON ml.id = o.linha_principal_id
             WHERE $v AND $cond AND $w
               AND NOT EXISTS (SELECT 1 FROM oportunidade_ambientes a WHERE a.oportunidade_id = o.id AND a.valor > 0)
             GROUP BY g",
            array_merge($pp, $p)
        ) as $l) {
            $somar($l);
        }
        $iv = $fin ? self::investimento($f, $f['de'], $f['ate'], 'linha') : [];
        $listas = [];
        foreach (Db::todas("SELECT id, valor, margem_percentual, ordem FROM listas WHERE tipo = 'linha' ORDER BY ordem, valor") as $l) {
            $listas[(string) $l['id']] = $l;
        }
        $saida = [];
        foreach (array_unique(array_merge(array_keys($r), array_keys($iv))) as $k) {
            $k = (string) $k;
            $x = $r[$k] ?? ['vendas' => 0, 'faturamento' => 0.0, 'vendas_anuncio' => 0, 'faturamento_anuncio' => 0.0, 'lucro_anuncio' => 0.0, 'sem_margem' => 0.0];
            $margemLinha = isset($listas[$k]) && $listas[$k]['margem_percentual'] !== null ? (float) $listas[$k]['margem_percentual'] : null;
            // Com faturamento de anúncio: média ponderada das margens das vendas (tipo de produto, senão a linha);
            // parte sem margem nenhuma → "—". Sem faturamento de anúncio: a margem da linha, se houver.
            if ($x['faturamento_anuncio'] > 0.005) {
                $margem = $x['sem_margem'] > 0.005 ? null : round($x['lucro_anuncio'] / $x['faturamento_anuncio'] * 100, 2);
            } else {
                $margem = $margemLinha;
            }
            $linha = [
                'id' => (int) $k,
                'nome' => $k === '0' ? 'Sem linha' : (string) ($listas[$k]['valor'] ?? 'Linha ' . $k),
                'ordem' => $k === '0' ? PHP_INT_MAX : (int) ($listas[$k]['ordem'] ?? PHP_INT_MAX - 1),
                'vendas' => $x['vendas'],
                'faturamento' => round($x['faturamento'], 2),
                'ticket' => self::div($x['faturamento'], $x['vendas']),
            ];
            if ($fin) {
                $inv = (float) ($iv[$k]['investimento'] ?? 0.0);
                $roas = $semCusto ? null : self::div($x['faturamento_anuncio'], $inv);
                $linha += [
                    'investimento' => round($inv, 2),
                    'faturamento_anuncio' => round($x['faturamento_anuncio'], 2),
                    'roas' => $roas,
                    'margem' => $margem,
                    'roas_margem' => $roas === null || $margem === null ? null : $roas * $margem / 100,
                ];
            }
            $saida[] = $linha;
        }
        usort($saida, static fn($a, $b) => [$a['ordem'], $a['nome']] <=> [$b['ordem'], $b['nome']]);
        return $saida;
    }
}

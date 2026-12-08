<?php
// Consultas da tela Campanhas (Etapa 5): árvore Campanha > Conjunto > Anúncio com investimento e conversas da Meta
// (meta_insights_diarios, data local da conta) e leads do CRM (criado_em em UTC, convertido pelo fuso da loja).
declare(strict_types=1);

final class MetaRepository
{
    public const FILTROS_STATUS = [
        'todos' => 'Todos',
        'ativos' => 'Ativos',
        'pausados' => 'Pausados',
        'arquivados' => 'Arquivados ou excluídos',
        'sem_dados' => 'Sem dados da Meta ou fora da sincronização',
        'com_gasto' => 'Com investimento no período',
    ];

    public const STATUS_ROTULO = [
        'ACTIVE' => 'Ativo', 'PAUSED' => 'Pausado', 'CAMPAIGN_PAUSED' => 'Campanha pausada', 'ADSET_PAUSED' => 'Conjunto pausado',
        'ARCHIVED' => 'Arquivado', 'DELETED' => 'Excluído', 'IN_PROCESS' => 'Em processamento', 'WITH_ISSUES' => 'Com problemas',
        'PENDING_REVIEW' => 'Em análise', 'DISAPPROVED' => 'Reprovado', 'PREAPPROVED' => 'Pré-aprovado', 'PENDING_BILLING_INFO' => 'Aguardando pagamento',
    ];

    /** Grupo do status para filtro e cor: ativo, pausado, arquivado, sumido (não veio na última sincronização), outro. */
    public static function grupoStatus(?string $efetivo, ?string $vistoEm, ?string $ultimaEstrutura): string
    {
        if ($efetivo === 'ACTIVE') {
            $g = 'ativo';
        } elseif (in_array($efetivo, ['PAUSED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED'], true)) {
            $g = 'pausado';
        } elseif (in_array($efetivo, ['ARCHIVED', 'DELETED'], true)) {
            return 'arquivado';
        } else {
            $g = 'outro';
        }
        if ($ultimaEstrutura !== null && ($vistoEm === null || $vistoEm < $ultimaEstrutura)) {
            return 'sumido';
        }
        return $g;
    }

    public static function rotuloStatus(?string $efetivo, string $grupo): string
    {
        if ($grupo === 'sumido') {
            return $efetivo === null ? 'Sem dados da Meta' : 'Fora da última sincronização';
        }
        return self::STATUS_ROTULO[$efetivo ?? ''] ?? ($efetivo ?? 'Sem status');
    }

    /**
     * Árvore do período (datas locais 'Y-m-d', inclusivas). Devolve ['campanhas' => [...], 'total' => [...], 'totalFiltrado' => [...]].
     */
    public static function arvore(string $de, string $ate, string $filtro): array
    {
        $ultima = ConfiguracaoRepository::get('meta_ads_estrutura_ok_em');
        $ins = [];
        foreach (['campanha', 'conjunto', 'anuncio'] as $nivel) {
            $ins[$nivel] = [];
            foreach (Db::todas(
                'SELECT objeto_id, SUM(investimento) AS inv, SUM(conversas_iniciadas) AS conv, SUM(impressoes) AS imp, SUM(cliques_link) AS cli
                 FROM meta_insights_diarios WHERE nivel = ? AND data BETWEEN ? AND ? GROUP BY objeto_id',
                [$nivel, $de, $ate]
            ) as $r) {
                $ins[$nivel][(string) $r['objeto_id']] = $r;
            }
        }
        [$iniUtc, $fimUtc] = Periodo::intervaloUtc($de, $ate);
        $leads = [];
        foreach (['campanha' => 'campanha_id', 'conjunto' => 'conjunto_id', 'anuncio' => 'anuncio_id'] as $nivel => $col) {
            $leads[$nivel] = [];
            foreach (Db::todas(
                "SELECT $col AS id, COUNT(*) AS n FROM oportunidades
                 WHERE $col IS NOT NULL AND excluido_em IS NULL AND is_teste = 0 AND criado_em >= ? AND criado_em < ? GROUP BY $col",
                [$iniUtc, $fimUtc]
            ) as $r) {
                $leads[$nivel][(string) $r['id']] = (int) $r['n'];
            }
        }
        $num = static function (string $nivel, string $id) use ($ins, $leads): array {
            $i = $ins[$nivel][$id] ?? null;
            return [
                'investimento' => $i ? (string) $i['inv'] : '0.00',
                'conversas' => $i ? (int) $i['conv'] : 0,
                'impressoes' => $i ? (int) $i['imp'] : 0,
                'cliques' => $i ? (int) $i['cli'] : 0,
                'leads' => $leads[$nivel][$id] ?? 0,
            ];
        };
        $item = static function (string $nivel, array $o) use ($num, $ultima): array {
            $g = self::grupoStatus($o['effective_status'], $o['visto_em'], $ultima);
            return $o + $num($nivel, (string) $o['id']) + ['grupo' => $g, 'status_rotulo' => self::rotuloStatus($o['effective_status'], $g), 'filhos' => []];
        };

        $anuncios = [];
        foreach (Db::todas('SELECT id, conjunto_id, campanha_id, nome, status, effective_status, linha_id, visto_em FROM meta_anuncios') as $a) {
            $anuncios[(string) ($a['conjunto_id'] ?? '')][] = $item('anuncio', $a);
        }
        $conjuntos = [];
        foreach (Db::todas('SELECT id, campanha_id, nome, status, effective_status, linha_id, visto_em FROM meta_conjuntos') as $j) {
            $x = $item('conjunto', $j);
            $x['filhos'] = self::ordenar($anuncios[(string) $j['id']] ?? []);
            $conjuntos[(string) ($j['campanha_id'] ?? '')][] = $x;
        }
        $campanhas = [];
        $total = self::zero();
        $filtrado = self::zero();
        foreach (Db::todas('SELECT id, nome, status, effective_status, objetivo, linha_id, frase_inicial, criado_meta_em, visto_em FROM meta_campanhas') as $c) {
            $x = $item('campanha', $c);
            $x['filhos'] = self::ordenar($conjuntos[(string) $c['id']] ?? []);
            self::somar($total, $x);
            if (!self::passa($x, $filtro)) {
                continue;
            }
            self::somar($filtrado, $x);
            $campanhas[] = $x;
        }
        return ['campanhas' => self::ordenar($campanhas), 'total' => $total, 'totalFiltrado' => $filtrado];
    }

    private static function passa(array $c, string $filtro): bool
    {
        return match ($filtro) {
            'ativos' => $c['grupo'] === 'ativo',
            'pausados' => $c['grupo'] === 'pausado',
            'arquivados' => $c['grupo'] === 'arquivado',
            'sem_dados' => $c['grupo'] === 'sumido',
            'com_gasto' => MetaSync::centavos(MetaSync::decimal($c['investimento'])) > 0,
            default => true,
        };
    }

    private static function ordenar(array $itens): array
    {
        usort($itens, static fn($a, $b) => [-MetaSync::centavos(MetaSync::decimal($a['investimento'])), -$a['leads'], mb_strtolower($a['nome'])]
            <=> [-MetaSync::centavos(MetaSync::decimal($b['investimento'])), -$b['leads'], mb_strtolower($b['nome'])]);
        return $itens;
    }

    private static function zero(): array
    {
        return ['investimento_cent' => 0, 'conversas' => 0, 'leads' => 0, 'campanhas' => 0];
    }

    private static function somar(array &$t, array $x): void
    {
        $t['investimento_cent'] += MetaSync::centavos(MetaSync::decimal($x['investimento']));
        $t['conversas'] += $x['conversas'];
        $t['leads'] += $x['leads'];
        $t['campanhas']++;
    }

    /** Leads do período sem campanha (para o gestor atribuir à mão). */
    public static function semOrigem(string $de, string $ate, int $pagina, int $porPagina = 30): array
    {
        [$iniUtc, $fimUtc] = Periodo::intervaloUtc($de, $ate);
        // Sem campanha: inclui quem tem só o ID do anúncio que a Meta não reconheceu (ou ainda não sincronizado)
        $where = "o.excluido_em IS NULL AND o.is_teste = 0 AND o.campanha_id IS NULL AND o.criado_em >= ? AND o.criado_em < ?";
        $total = (int) Db::valor("SELECT COUNT(*) FROM oportunidades o WHERE $where", [$iniUtc, $fimUtc]);
        $off = max(0, ($pagina - 1) * $porPagina);
        $linhas = Db::todas(
            "SELECT o.id, o.titulo, o.criado_em, o.anuncio_id, c.nome AS contato, l.valor AS origem,
                    EXISTS(SELECT 1 FROM conversas cv WHERE cv.oportunidade_id = o.id) AS tem_conversa
             FROM oportunidades o JOIN contatos c ON c.id = o.contato_id LEFT JOIN listas l ON l.id = o.origem_id
             WHERE $where ORDER BY o.criado_em DESC, o.id DESC LIMIT $porPagina OFFSET $off",
            [$iniUtc, $fimUtc]
        );
        return [$linhas, $total];
    }

    /** Campanhas para o seletor de atribuição manual. */
    public static function campanhasParaSelecao(): array
    {
        return Db::todas("SELECT id, nome, effective_status FROM meta_campanhas ORDER BY (effective_status = 'ACTIVE') DESC, nome");
    }
}


<?php
// Oportunidades (tabela oportunidades). Toda consulta passa por Acesso::escopoLeads().
declare(strict_types=1);

final class OportunidadeRepository
{
    /** Campos que a ficha pode editar diretamente. */
    public const CAMPOS_FICHA = [
        'titulo', 'linha_principal_id', 'tipo_produto_id', 'origem_id', 'situacao_imovel_id', 'prazo_previsto',
        'faixa_orcamento_id', 'arquiteto_parceiro', 'concorrentes', 'is_teste', 'motivo_obs',
    ];

    /** Comercial não vê tarefas de parcela (Acesso::escopoTarefas): a contagem do cartão também não conta. */
    private static function selectCartao(): string
    {
        return str_replace('/*SEM_FIN*/', Acesso::ehComercial() ? " AND (t.automacao IS NULL OR t.automacao <> 'fin_parcela')" : '', self::SELECT_CARTAO);
    }

    private const SELECT_CARTAO = "
        SELECT o.id, o.contato_id, o.funil_id, o.etapa_id, o.vendedor_id, o.titulo, o.valor_orcamento, o.valor_venda,
               o.anuncio_id, o.campanha_id, o.is_teste, o.qualificado, o.etapa_alterada_em, o.primeira_mensagem_em,
               o.primeira_resposta_em, o.criado_em, o.atualizado_em, o.excluido_em, o.venda_presencial,
               c.nome AS contato_nome, c.cidade, c.whatsapp,
               e.tipo AS etapa_tipo,
               ll.valor AS linha, lo.valor AS origem,
               (SELECT COUNT(*) FROM tarefas t WHERE t.oportunidade_id = o.id AND t.concluida_em IS NULL AND t.cancelada_em IS NULL/*SEM_FIN*/) AS tarefas_pendentes,
               (SELECT MIN(t.vence_em) FROM tarefas t WHERE t.oportunidade_id = o.id AND t.concluida_em IS NULL AND t.cancelada_em IS NULL/*SEM_FIN*/) AS tarefa_proxima,
               (SELECT MAX(cv.id) FROM conversas cv WHERE cv.oportunidade_id = o.id) AS conversa_id,
               (SELECT cv.aguardando_desde FROM conversas cv WHERE cv.oportunidade_id = o.id ORDER BY cv.id DESC LIMIT 1) AS conversa_aguardando
        FROM oportunidades o
        JOIN contatos c ON c.id = o.contato_id
        JOIN etapas e ON e.id = o.etapa_id
        LEFT JOIN listas ll ON ll.id = o.linha_principal_id
        LEFT JOIN listas lo ON lo.id = o.origem_id";

    /** Uma oportunidade dentro do escopo do usuário (ou null). */
    public static function buscar(int $id): ?array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        return Db::linha(
            "SELECT o.*, e.tipo AS etapa_tipo, e.nome AS etapa_nome, e.ordem AS etapa_ordem, f.nome AS funil_nome
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN funis f ON f.id = o.funil_id
             WHERE o.id = ? AND o.excluido_em IS NULL AND $esc",
            array_merge([$id], $p)
        );
    }

    /** Oportunidade aberta (etapa tipo aberta) mais recente do contato, se houver. */
    public static function abertaDoContato(int $contatoId): ?array
    {
        return Db::linha(
            "SELECT o.id, o.funil_id, o.etapa_id FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE o.contato_id = ? AND o.excluido_em IS NULL AND e.tipo = 'aberta' ORDER BY o.id DESC LIMIT 1",
            [$contatoId]
        );
    }

    public static function doContato(int $contatoId): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        return Db::todas(
            "SELECT o.id, o.titulo, o.valor_orcamento, o.valor_venda, o.criado_em, e.nome AS etapa_nome, e.tipo AS etapa_tipo,
                    f.nome AS funil_nome, ll.valor AS linha
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN funis f ON f.id = o.funil_id
             LEFT JOIN listas ll ON ll.id = o.linha_principal_id
             WHERE o.contato_id = ? AND o.excluido_em IS NULL AND $esc ORDER BY o.id DESC",
            array_merge([$contatoId], $p)
        );
    }

    public static function criar(array $d): int
    {
        $d['criado_em'] = agora_utc();
        $d['atualizado_em'] = agora_utc();
        $d['etapa_alterada_em'] = agora_utc();
        $cols = implode(', ', array_keys($d));
        $marc = implode(', ', array_fill(0, count($d), '?'));
        Db::q("INSERT INTO oportunidades ($cols) VALUES ($marc)", array_values($d));
        return Db::ultimoId();
    }

    /** Atualiza colunas livres (os nomes vêm sempre do código, nunca do navegador). */
    public static function atualizar(int $id, array $d): void
    {
        if (!$d) {
            return;
        }
        foreach (array_keys($d) as $col) {
            if (!preg_match('/^[a-z_]+$/', $col)) {
                throw new InvalidArgumentException('Coluna inválida');
            }
        }
        $vendedorAntes = array_key_exists('vendedor_id', $d) ? Db::valor('SELECT vendedor_id FROM oportunidades WHERE id = ?', [$id]) : null;
        $sets = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($d)));
        Db::q("UPDATE oportunidades SET $sets, atualizado_em = ? WHERE id = ?", array_merge(array_values($d), [gmdate('Y-m-d H:i:s'), $id]));
        if (array_key_exists('vendedor_id', $d) && (string) $vendedorAntes !== (string) $d['vendedor_id']) {
            self::aoTrocarVendedor($id, $vendedorAntes !== null ? (int) $vendedorAntes : null, $d['vendedor_id'] !== null ? (int) $d['vendedor_id'] : null);
        }
    }

    /**
     * Lead mudou de vendedor: a conversa do WhatsApp passa para o novo vendedor (ou fica sem atribuição).
     * O acesso já segue a oportunidade (Acesso::escopoConversas); isto mantém atribuida_a coerente e auditado.
     */
    public static function aoTrocarVendedor(int $opId, ?int $antes, ?int $depois): void
    {
        foreach (Db::todas('SELECT id, atribuida_a FROM conversas WHERE oportunidade_id = ?', [$opId]) as $cv) {
            if ((string) $cv['atribuida_a'] === (string) $depois) {
                continue;
            }
            Db::q('UPDATE conversas SET atribuida_a = ?, atualizado_em = ? WHERE id = ?', [$depois, agora_utc(), (int) $cv['id']]);
            Auditoria::registrar('conversa_reatribuida', 'conversas', (int) $cv['id'], [
                'oportunidade' => $opId, 'vendedor_antes' => $antes, 'vendedor_depois' => $depois, 'atribuida_antes' => $cv['atribuida_a'],
            ]);
        }
    }

    /**
     * Monta WHERE dos filtros comuns (Kanban e Leads). Devolve [sql, params].
     * Filtros: funil, etapa, linha, origem, campanha, vendedor, de, ate (datas locais), so_testes, qualificado, q.
     */
    public static function filtros(array $f): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        $w = ['o.excluido_em IS NULL', $esc];
        $mapa = ['funil' => 'o.funil_id', 'etapa' => 'o.etapa_id', 'linha' => 'o.linha_principal_id', 'origem' => 'o.origem_id', 'vendedor' => 'o.vendedor_id'];
        foreach ($mapa as $chave => $col) {
            if (!empty($f[$chave]) && ctype_digit((string) $f[$chave])) {
                $w[] = "$col = ?";
                $p[] = (int) $f[$chave];
            }
        }
        if (!empty($f['campanha']) && preg_match('/^\d{1,32}$/', (string) $f['campanha'])) {
            $w[] = 'o.campanha_id = ?';
            $p[] = (string) $f['campanha'];
        }
        [$de, $ate] = Periodo::intervaloUtc($f['de'] ?? '', $f['ate'] ?? '');
        if ($de) {
            $w[] = 'o.criado_em >= ?';
            $p[] = $de;
        }
        if ($ate) {
            $w[] = 'o.criado_em < ?';
            $p[] = $ate;
        }
        if (($f['so_testes'] ?? '') === '1') {
            $w[] = 'o.is_teste = 1';
        }
        if (isset($f['qualificado']) && in_array((string) $f['qualificado'], ['0', '1'], true)) {
            $w[] = 'o.qualificado = ?';
            $p[] = (int) $f['qualificado'];
        } elseif (($f['qualificado'] ?? '') === 'nao_avaliado') {
            $w[] = 'o.qualificado IS NULL';
        }
        // Alertas (Etapa 3): a lista de IDs vem do cálculo com horário comercial
        if (($f['alerta'] ?? '') !== '') {
            $ids = array_map(static fn($l) => (int) $l['id'], $f['alerta'] === 'parada' ? Alertas::paradas() : Alertas::semAtendimento());
            $w[] = $ids ? 'o.id IN (' . implode(',', $ids) . ')' : '1=0';
        }
        if (($f['q'] ?? '') !== '') {
            $q = '%' . ContatoRepository::escaparLike((string) $f['q']) . '%';
            $cond = 'c.nome LIKE ? OR o.titulo LIKE ? OR c.email LIKE ?';
            array_push($p, $q, $q, $q);
            $digitos = preg_replace('/\D/', '', (string) $f['q']);
            if (strlen($digitos) >= 4) {
                $cond .= ' OR c.whatsapp LIKE ? OR c.whatsapp_variante LIKE ?';
                array_push($p, '%' . $digitos . '%', '%' . $digitos . '%');
            }
            $w[] = "($cond)";
        }
        return [implode(' AND ', $w), $p];
    }

    /** Cartões do Kanban: para cada etapa, os mais recentes (limite por coluna). Devolve [etapa_id => cartões]. */
    public static function cartoesKanban(int $funilId, array $etapaIds, array $f, int $limitePorEtapa = 200): array
    {
        $saida = [];
        foreach ($etapaIds as $etapaId) {
            $f2 = $f;
            $f2['funil'] = $funilId;
            $f2['etapa'] = (int) $etapaId;
            [$w, $p] = self::filtros($f2);
            $saida[(int) $etapaId] = Db::todas(
                self::selectCartao() . " WHERE $w ORDER BY o.etapa_alterada_em DESC, o.id DESC LIMIT " . (int) $limitePorEtapa,
                $p
            );
        }
        return $saida;
    }

    /** Totais por etapa (contagem e soma de valor) para os cabeçalhos das colunas. */
    public static function totaisPorEtapa(int $funilId, array $f): array
    {
        $f['funil'] = $funilId;
        [$w, $p] = self::filtros($f);
        $linhas = Db::todas(
            "SELECT o.etapa_id, COUNT(*) AS qtd,
                    SUM(CASE WHEN e.tipo IN ('ganho','cancelado') THEN COALESCE(o.valor_venda, 0) ELSE COALESCE(o.valor_orcamento, 0) END) AS soma
             FROM oportunidades o JOIN contatos c ON c.id = o.contato_id JOIN etapas e ON e.id = o.etapa_id
             WHERE $w GROUP BY o.etapa_id",
            $p
        );
        $t = [];
        foreach ($linhas as $l) {
            $t[(int) $l['etapa_id']] = ['qtd' => (int) $l['qtd'], 'soma' => (float) $l['soma']];
        }
        return $t;
    }

    /**
     * Polling do Kanban: IDs alterados desde o instante (no escopo do usuário) e, desses,
     * os cartões que continuam batendo com o funil e os filtros. Os demais a tela remove.
     */
    public static function alteradosDesde(int $funilId, string $desdeUtc, array $f): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        $ids = array_map('intval', array_column(Db::todas(
            "SELECT o.id FROM oportunidades o WHERE o.atualizado_em > ? AND $esc ORDER BY o.atualizado_em LIMIT 500",
            array_merge([$desdeUtc], $p)
        ), 'id'));
        if (!$ids) {
            return [[], []];
        }
        $f['funil'] = $funilId;
        [$w, $pw] = self::filtros($f);
        $marc = implode(',', array_fill(0, count($ids), '?'));
        $cartoes = Db::todas(self::selectCartao() . " WHERE $w AND o.id IN ($marc)", array_merge($pw, $ids));
        return [$ids, $cartoes];
    }

    public static function cartao(int $id): ?array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        return Db::linha(self::selectCartao() . " WHERE o.id = ? AND $esc", array_merge([$id], $p));
    }

    /** Lista de leads com filtros e paginação. Devolve [linhas, total]. */
    public static function listar(array $f, int $pagina, int $porPagina = 50): array
    {
        [$w, $p] = self::filtros($f);
        $base = "FROM oportunidades o JOIN contatos c ON c.id = o.contato_id JOIN etapas e ON e.id = o.etapa_id
                 JOIN funis fu ON fu.id = o.funil_id
                 LEFT JOIN listas ll ON ll.id = o.linha_principal_id LEFT JOIN listas lo ON lo.id = o.origem_id
                 LEFT JOIN meta_campanhas mc ON mc.id = o.campanha_id
                 WHERE $w";
        $total = (int) Db::valor("SELECT COUNT(*) $base", $p);
        $limite = $porPagina > 0 ? ' LIMIT ' . $porPagina . ' OFFSET ' . max(0, ($pagina - 1) * $porPagina) : '';
        $linhas = Db::todas(
            "SELECT o.id, o.titulo, o.criado_em, o.qualificado, o.valor_orcamento, o.valor_venda, o.data_venda, o.is_teste,
                    o.atribuicao_tipo, o.anuncio_id,
                    c.nome AS contato_nome, c.whatsapp, c.email, c.cidade, c.uf,
                    fu.nome AS funil, e.nome AS etapa, e.tipo AS etapa_tipo, ll.valor AS linha, lo.valor AS origem, mc.nome AS campanha
             $base ORDER BY o.criado_em DESC, o.id DESC$limite",
            $p
        );
        return [$linhas, $total];
    }

    /** Ganhos (por data_venda) e perdidos (por fechado_em) de um mês local 'YYYY-MM'. */
    public static function finalizadosDoMes(string $mes): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        [$ini, $fim] = Periodo::mesUtc($mes);
        $dataIni = $mes . '-01';
        $dataFim = (new DateTimeImmutable($dataIni))->modify('first day of next month')->format('Y-m-d');
        $ganhos = Db::todas(
            "SELECT o.id, o.valor_venda, o.data_venda, o.venda_presencial, o.is_teste, c.nome AS contato_nome, f.nome AS funil, ll.valor AS linha, lo.valor AS origem
             FROM oportunidades o JOIN contatos c ON c.id = o.contato_id JOIN etapas e ON e.id = o.etapa_id JOIN funis f ON f.id = o.funil_id
             LEFT JOIN listas ll ON ll.id = o.linha_principal_id LEFT JOIN listas lo ON lo.id = o.origem_id
             WHERE o.excluido_em IS NULL AND e.tipo = 'ganho' AND o.data_venda >= ? AND o.data_venda < ? AND $esc
             ORDER BY o.data_venda DESC",
            array_merge([$dataIni, $dataFim], $p)
        );
        $perdidos = Db::todas(
            "SELECT o.id, o.fechado_em, o.motivo_obs, o.is_teste, e.tipo AS etapa_tipo, c.nome AS contato_nome, f.nome AS funil, ll.valor AS linha,
                    COALESCE(mp.valor, mn.valor) AS motivo
             FROM oportunidades o JOIN contatos c ON c.id = o.contato_id JOIN etapas e ON e.id = o.etapa_id JOIN funis f ON f.id = o.funil_id
             LEFT JOIN listas ll ON ll.id = o.linha_principal_id
             LEFT JOIN listas mp ON mp.id = o.motivo_perda_id LEFT JOIN listas mn ON mn.id = o.motivo_nao_qualificado_id
             WHERE o.excluido_em IS NULL AND e.tipo IN ('perdido','nao_qualificado') AND o.fechado_em >= ? AND o.fechado_em < ? AND $esc
             ORDER BY o.fechado_em DESC",
            array_merge([$ini, $fim], $p)
        );
        return [$ganhos, $perdidos];
    }
}

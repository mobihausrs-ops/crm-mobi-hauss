<?php
// Kanban por funil: colunas = etapas ativas do funil (da tabela etapas, nada fixo no código).
declare(strict_types=1);

final class KanbanController
{
    public static function index(): void
    {
        $funis = array_values(array_filter(FunilRepository::todos(), static fn($f) => (int) $f['ativo'] === 1));
        $funilId = (int) ($_GET['funil'] ?? 0);
        if (!in_array($funilId, array_map(static fn($f) => (int) $f['id'], $funis), true)) {
            $funilId = (int) ($funis[0]['id'] ?? 0);
        }
        $f = self::filtros();
        $etapas = array_values(array_filter(EtapaRepository::doFunil($funilId), static fn($e) => (int) $e['ativa'] === 1));
        $ids = array_map(static fn($e) => (int) $e['id'], $etapas);
        View::render('kanban/index', [
            'titulo' => 'Kanban', 'menuAtivo' => 'kanban', 'usaSortable' => true,
            'funis' => $funis, 'funilId' => $funilId, 'etapas' => $etapas, 'f' => $f,
            'cartoes' => $funilId ? OportunidadeRepository::cartoesKanban($funilId, $ids, $f) : [],
            'totais' => $funilId ? OportunidadeRepository::totaisPorEtapa($funilId, $f) : [],
            'listas' => [
                'linha' => ListaRepository::doTipo('linha'),
                'origem' => ListaRepository::doTipo('origem'),
                'motivo_perda' => ListaRepository::doTipo('motivo_perda', true),
                'motivo_nao_qualificado' => ListaRepository::doTipo('motivo_nao_qualificado', true),
                'motivo_cancelamento' => ListaRepository::doTipo('motivo_cancelamento', true),
            ],
            'campanhas' => Db::todas('SELECT id, nome FROM meta_campanhas ORDER BY nome LIMIT 500'),
            'agora' => agora_utc(),
        ]);
    }

    /** GET JSON: cartões alterados desde o último instante (polling a cada 20 s). */
    public static function atualizacoes(): void
    {
        $desde = (string) ($_GET['desde'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $desde)) {
            Resposta::json(['ok' => false, 'erro' => 'Parâmetro desde inválido.'], 422);
        }
        // Pequena sobreposição de 2 s para não perder gravações no mesmo segundo
        $desdeAjustado = gmdate('Y-m-d H:i:s', strtotime($desde . ' UTC') - 2);
        $agora = agora_utc();
        $funilId = (int) ($_GET['funil'] ?? 0);
        [$ids, $linhas] = OportunidadeRepository::alteradosDesde($funilId, $desdeAjustado, self::filtros());
        $cartoes = array_map([self::class, 'cartaoJson'], $linhas);
        Resposta::json(['ok' => true, 'agora' => $agora, 'alterados' => $ids, 'cartoes' => $cartoes]);
    }

    /** Dados de um cartão para a tela (já com textos prontos). */
    public static function cartaoJson(?array $c): ?array
    {
        if (!$c) {
            return null;
        }
        $valor = in_array($c['etapa_tipo'], ['ganho', 'cancelado'], true) ? $c['valor_venda'] : $c['valor_orcamento'];
        $diasEtapa = $c['etapa_alterada_em'] ? (int) floor((time() - strtotime($c['etapa_alterada_em'] . ' UTC')) / 86400) : 0;
        $semResposta = null;
        if ($c['etapa_tipo'] === 'aberta') {
            if (!empty($c['conversa_id'])) {
                // Com conversa: última mensagem do cliente ainda sem resposta (Etapa 4)
                $semResposta = $c['conversa_aguardando'] ? Tempo::decorrido($c['conversa_aguardando']) : null;
            } elseif ($c['primeira_resposta_em'] === null) {
                $semResposta = Tempo::decorrido($c['primeira_mensagem_em'] ?? $c['criado_em']);
            }
        }
        return [
            'id' => (int) $c['id'],
            'funil_id' => (int) $c['funil_id'],
            'etapa_id' => (int) $c['etapa_id'],
            'excluido' => $c['excluido_em'] !== null,
            'nome' => (string) $c['contato_nome'],
            'linha' => (string) ($c['linha'] ?? ''),
            'cidade' => (string) ($c['cidade'] ?? ''),
            'origem' => (string) ($c['origem'] ?? ''),
            'anuncio' => $c['anuncio_id'] !== null,
            'valor' => $valor !== null ? (float) $valor : null,
            'valor_txt' => $valor !== null ? moeda($valor) : '',
            'dias_etapa' => $diasEtapa,
            'sem_resposta' => $semResposta,
            'teste' => (int) $c['is_teste'] === 1,
            'presencial' => (int) $c['venda_presencial'] === 1,
            'valor_orcamento' => $c['valor_orcamento'] !== null ? (float) $c['valor_orcamento'] : null,
            'tarefas' => (int) ($c['tarefas_pendentes'] ?? 0),
            'tarefa_atrasada' => ($c['tarefa_proxima'] ?? null) !== null && $c['tarefa_proxima'] < agora_utc(),
        ];
    }

    public static function filtros(): array
    {
        $f = [];
        foreach (['linha', 'origem', 'vendedor'] as $c) {
            $f[$c] = ctype_digit((string) ($_GET[$c] ?? '')) ? (string) $_GET[$c] : '';
        }
        $f['campanha'] = preg_match('/^\d{1,32}$/', (string) ($_GET['campanha'] ?? '')) ? (string) $_GET['campanha'] : '';
        $f['de'] = Periodo::dataValida((string) ($_GET['de'] ?? '')) ? (string) $_GET['de'] : '';
        $f['ate'] = Periodo::dataValida((string) ($_GET['ate'] ?? '')) ? (string) $_GET['ate'] : '';
        $f['so_testes'] = ($_GET['so_testes'] ?? '') === '1' ? '1' : '';
        $f['q'] = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        return $f;
    }
}

<?php
// Tarefas (tela, ficha e cartão do Kanban), alertas do cabeçalho e notificações.
declare(strict_types=1);

final class TarefasController
{
    public static function index(): void
    {
        $aba = is_string($_GET['aba'] ?? null) && isset(TarefaRepository::ABAS[$_GET['aba']]) ? $_GET['aba'] : 'hoje';
        $tipo = is_string($_GET['tipo'] ?? null) && isset(TarefaRepository::TIPOS[$_GET['tipo']]) ? $_GET['tipo'] : '';
        $pagina = min(10000, max(1, (int) ($_GET['p'] ?? 1)));
        [$tarefas, $total] = TarefaRepository::listar($aba, $tipo, $pagina);
        if (!$tarefas && $pagina > 1 && $total > 0) {
            redirecionar('/tarefas?' . http_build_query(array_filter(['aba' => $aba, 'tipo' => $tipo, 'p' => (int) ceil($total / 50)])));
        }
        View::render('tarefas/index', [
            'titulo' => 'Tarefas', 'menuAtivo' => 'tarefas', 'aba' => $aba, 'tipo' => $tipo, 'tarefas' => $tarefas,
            'total' => $total, 'pagina' => $pagina, 'porPagina' => 50, 'contadores' => TarefaRepository::contadores(),
        ]);
    }

    /** POST: cria ou edita. Campos: id, oportunidade_id, titulo, tipo, vence (datetime-local), descricao. */
    public static function salvar(): void
    {
        $id = post_int('id');
        $voltar = '/tarefas';
        $titulo = post_texto('titulo', 200);
        $tipo = post_texto('tipo', 20);
        $vence = self::venceUtc(post_texto('vence', 16));
        $descricao = post_texto('descricao', 2000);
        $opId = post_int('oportunidade_id');
        $erros = [];
        if ($titulo === '') {
            $erros[] = 'informe o título';
        }
        if (!isset(TarefaRepository::TIPOS[$tipo])) {
            $erros[] = 'escolha o tipo';
        }
        if ($vence === null) {
            $erros[] = 'informe data e hora válidas';
        }
        if ($erros) {
            Retorno::erro('Confira: ' . implode(', ', $erros) . '.', $voltar);
        }
        $d = ['titulo' => $titulo, 'tipo' => $tipo, 'vence_em' => $vence, 'descricao' => $descricao !== '' ? $descricao : null];

        if ($id) {
            $t = TarefaRepository::buscar($id);
            if (!$t) {
                Retorno::erro('Tarefa não encontrada.', $voltar, 404);
            }
            TarefaRepository::atualizar($id, $d);
            Auditoria::registrar('tarefa_editada', 'tarefas', $id);
            Retorno::ok('Tarefa salva.', $voltar, ['tarefa_id' => $id]);
        }

        $responsavel = (int) Auth::id();
        if ($opId) {
            $op = OportunidadeRepository::buscar($opId);
            if (!$op) {
                Retorno::erro('Oportunidade não encontrada.', $voltar, 404);
            }
            $responsavel = $op['vendedor_id'] !== null ? (int) $op['vendedor_id'] : $responsavel;
        }
        $novo = TarefaRepository::criar($d + [
            'oportunidade_id' => $opId ?: null, 'usuario_id' => $responsavel, 'origem' => 'manual', 'criado_por' => (int) Auth::id(),
        ]);
        Auditoria::registrar('tarefa_criada', 'tarefas', $novo, ['oportunidade_id' => $opId]);
        Retorno::ok('Tarefa criada para ' . data_br($vence) . '.', $voltar, ['tarefa_id' => $novo]);
    }

    /** POST: conclui. Responde se era follow-up, para a tela oferecer "Registrar anotação" e "Agendar próximo". */
    public static function concluir(int $id): void
    {
        $t = TarefaRepository::buscar($id);
        if (!$t || $t['cancelada_em'] !== null) {
            Retorno::erro('Tarefa não encontrada.', '/tarefas', 404);
        }
        if ($t['concluida_em'] === null) {
            TarefaRepository::atualizar($id, ['concluida_em' => agora_utc()]);
            Auditoria::registrar('tarefa_concluida', 'tarefas', $id);
            PosVenda::aoConcluirTarefa($id); // Etapa 9: "Pedir avaliação" e "Pedir foto" marcam o pedido
        }
        Retorno::ok('Tarefa concluída.', '/tarefas', [
            // Lead de outro vendedor (item 16): sem "Registrar anotação" nem "Agendar próximo", que exigem acesso ao lead
            'follow_up' => $t['tipo'] === 'follow_up' && $t['oportunidade_id'] !== null && !$t['lead_restrito'],
            'oportunidade_id' => $t['oportunidade_id'] !== null && !$t['lead_restrito'] ? (int) $t['oportunidade_id'] : null,
            'nome' => (string) ($t['contato_nome'] ?? ''),
        ]);
    }

    public static function reabrir(int $id): void
    {
        $t = TarefaRepository::buscar($id);
        if (!$t || $t['cancelada_em'] !== null) {
            Retorno::erro('Tarefa não encontrada.', '/tarefas', 404);
        }
        $estavaConcluida = $t['concluida_em'] !== null;
        TarefaRepository::atualizar($id, ['concluida_em' => null]);
        Auditoria::registrar('tarefa_reaberta', 'tarefas', $id);
        if ($estavaConcluida) {
            PosVenda::aoReabrirTarefa($id); // ressalva 12 da Etapa 9: reabrir "Pedir avaliação"/"Pedir foto" desmarca o pedido
        }
        Retorno::ok('Tarefa reaberta.', '/tarefas?aba=concluidas');
    }

    /** GET JSON: contadores do cabeçalho e leads sem atendimento (polling da tela). */
    public static function alertas(): void
    {
        Resposta::json(self::dadosAlertas());
    }

    /** Contadores do cabeçalho e últimas notificações (também vão no polling de /api/novidades da caixa de entrada). */
    public static function dadosAlertas(): array
    {
        $ultimas = array_map(static fn($n) => [
            'id' => (int) $n['id'], 'texto' => (string) $n['texto'], 'link' => $n['link'] ? url((string) $n['link']) : '#',
            'lida' => $n['lida_em'] !== null, 'quando' => Tempo::ha($n['criado_em']),
        ], NotificacaoRepository::ultimas((int) Auth::id(), 10));
        return ['ok' => true, 'ultimas' => $ultimas] + Alertas::resumo(true);
    }

    /** POST JSON {ids: [...]}: marca como lidas só as notificações exibidas no sino. */
    public static function marcarNotificacoesLidas(): void
    {
        $ids = Requisicao::json()['ids'] ?? [];
        $n = NotificacaoRepository::marcarLidas((int) Auth::id(), is_array($ids) ? $ids : []);
        Resposta::json(['ok' => true, 'marcadas' => $n, 'notificacoes' => NotificacaoRepository::naoLidas((int) Auth::id())]);
    }

    /** GET JSON: oportunidades abertas para ligar uma tarefa (busca por nome ou telefone). */
    public static function buscarOportunidades(): void
    {
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
        if (mb_strlen($q) < 2) {
            Resposta::json(['ok' => true, 'itens' => []]);
        }
        [$w, $p] = OportunidadeRepository::filtros(['q' => $q]);
        $itens = Db::todas(
            "SELECT o.id, c.nome, c.whatsapp, f.nome AS funil, e.nome AS etapa FROM oportunidades o
             JOIN contatos c ON c.id = o.contato_id JOIN etapas e ON e.id = o.etapa_id JOIN funis f ON f.id = o.funil_id
             WHERE $w ORDER BY e.tipo = 'aberta' DESC, o.atualizado_em DESC LIMIT 10",
            $p
        );
        Resposta::json(['ok' => true, 'itens' => array_map(static fn($i) => [
            'id' => (int) $i['id'], 'nome' => $i['nome'], 'whatsapp' => Telefone::formatar($i['whatsapp']), 'funil' => $i['funil'], 'etapa' => $i['etapa'],
        ], $itens)]);
    }

    /** datetime-local (fuso da loja) → UTC, recusando datas impossíveis. */
    private static function venceUtc(string $v): ?string
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v, fuso_exibicao());
        if (!$dt || $dt->format('Y-m-d\TH:i') !== $v || (int) $dt->format('Y') < 2000 || (int) $dt->format('Y') > 2100) {
            return null;
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

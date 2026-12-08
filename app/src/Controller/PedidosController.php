<?php
// Etapa 9: pedidos (Kanban de pós-venda), ficha do pedido, pós-montagem e assistência técnica.
// O vendedor vê e mexe só nos pedidos dos próprios leads (Acesso::escopoPedidos). Nenhum valor em reais aqui.
declare(strict_types=1);

final class PedidosController
{
    public static function index(): void
    {
        $q = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 100);
        $pedidos = PedidoRepository::ativos($q);
        $colunas = array_fill_keys(array_keys(PedidoRepository::STATUS), []);
        $hoje = Periodo::hojeLocal();
        $alertas = ['atrasado' => 0, 'prazo_proximo' => 0];
        foreach ($pedidos as $p) {
            $p['situacao'] = PedidoRepository::situacaoPrazo($p, $hoje);
            if ($p['situacao'] !== null) {
                $alertas[$p['situacao']]++;
            }
            $colunas[$p['status']][] = $p;
        }
        View::render('pedidos/index', [
            'titulo' => 'Pedidos', 'menuAtivo' => 'pedidos', 'colunas' => $colunas, 'q' => $q, 'alertas' => $alertas,
            'assistencias' => PedidoRepository::assistenciasAbertas(), 'usaSortable' => true,
        ]);
    }

    public static function ver(int $id): void
    {
        $p = self::pedido($id);
        $p['situacao'] = PedidoRepository::situacaoPrazo($p);
        View::render('pedidos/ver', [
            'titulo' => 'Pedido · ' . $p['contato_nome'], 'menuAtivo' => 'pedidos', 'p' => $p,
            'assistencias' => PedidoRepository::assistenciasDoPedido($id),
            'compromissos' => CompromissoRepository::daOportunidade((int) $p['oportunidade_id']),
            'linkGoogle' => trim((string) ConfiguracaoRepository::get('posvenda_link_google', '')),
        ]);
    }

    /** POST: dados do pedido (número, datas, montador, observação). O status muda pela ação própria. */
    public static function salvar(int $id): void
    {
        $p = self::pedido($id);
        $voltar = "/pedidos/$id";
        if ($p['cancelado_em'] !== null) {
            Retorno::erro('Este pedido foi cancelado junto com a venda.', $voltar);
        }
        $numero = post_texto('numero', 30);
        $d = ['numero' => $numero !== '' ? $numero : null, 'montador' => post_texto('montador', 120) ?: null, 'observacao' => post_texto('observacao', 2000) ?: null];
        foreach (['data_contrato' => 'Data do contrato', 'prazo_entrega' => 'Prazo de entrega prometido', 'data_entrega' => 'Data de entrega', 'data_montagem' => 'Data de montagem'] as $c => $rot) {
            $v = post_texto($c, 10);
            if ($v !== '' && !Periodo::dataValida($v)) {
                Retorno::erro("$rot inválida.", $voltar, 422, ['exige' => [$c]]);
            }
            $d[$c] = $v !== '' ? $v : null;
        }
        if ($d['data_entrega'] !== null && $d['data_entrega'] > Periodo::hojeLocal()) {
            Retorno::erro('A data de entrega não pode ser no futuro (use o prazo prometido).', $voltar, 422, ['exige' => ['data_entrega']]);
        }
        if ($d['data_montagem'] !== null && $d['data_montagem'] > Periodo::hojeLocal()) {
            Retorno::erro('A data de montagem não pode ser no futuro (agende a montagem na agenda).', $voltar, 422, ['exige' => ['data_montagem']]);
        }
        $ordem = array_keys(PedidoRepository::STATUS);
        $pos = array_search($p['status'], $ordem, true);
        if ($pos >= array_search('entregue', $ordem, true) && $d['data_entrega'] === null) {
            Retorno::erro('Pedido entregue precisa da data de entrega.', $voltar, 422, ['exige' => ['data_entrega']]);
        }
        if ($pos >= array_search('montado', $ordem, true) && $d['data_montagem'] === null) {
            Retorno::erro('Pedido montado precisa da data de montagem.', $voltar, 422, ['exige' => ['data_montagem']]);
        }
        if ($numero !== '' && Db::valor('SELECT 1 FROM pedidos WHERE numero = ? AND id <> ?', [$numero, $id])) {
            Retorno::erro('Já existe outro pedido com este número.', $voltar, 422, ['exige' => ['numero']]);
        }
        PedidoRepository::atualizar($id, $d);
        // Auditoria sem dado pessoal: nome do montador e observação não entram, só se foram preenchidos
        Auditoria::registrar('pedido_editado', 'pedidos', $id, array_diff_key($d, ['observacao' => 1, 'montador' => 1]) + ['montador_preenchido' => $d['montador'] !== null]);
        PosVenda::depoisDeMudar($id); // data de montagem corrigida muda a recompra e as tarefas
        Retorno::ok('Pedido salvo.', $voltar);
    }

    /** POST (formulário ou JSON do Kanban): status. */
    public static function status(int $id): void
    {
        $p = self::pedido($id);
        $j = Requisicao::querJson() ? Requisicao::json() : [];
        $status = is_string($j['status'] ?? null) ? $j['status'] : post_texto('status', 20);
        $voltar = post_texto('voltar', 20) === 'ficha' ? "/pedidos/$id" : '/pedidos';
        try {
            PosVenda::mudarStatus($p, $status);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar);
        }
        Retorno::ok('Pedido movido para ' . PedidoRepository::STATUS[$status] . '.', $voltar, ['status' => $status]);
    }

    /** POST: registros da pós-montagem (NPS, avaliação no Google pedida/recebida, foto pedida/recebida). */
    public static function posMontagem(int $id): void
    {
        $p = self::pedido($id);
        $voltar = "/pedidos/$id";
        if ($p['cancelado_em'] !== null) {
            Retorno::erro('Este pedido foi cancelado junto com a venda.', $voltar);
        }
        $npsTxt = post_texto('nps', 2);
        if ($npsTxt !== '' && (!ctype_digit($npsTxt) || (int) $npsTxt > 10)) {
            Retorno::erro('A nota (NPS) vai de 0 a 10.', $voltar, 422, ['exige' => ['nps']]);
        }
        $nps = $npsTxt === '' ? null : (int) $npsTxt;
        $agora = agora_utc();
        $flag = static fn(string $campo, string $quando) => [$campo => post_bool($campo), $quando => post_bool($campo) ? ($p[$quando] ?? $agora) : null];
        $d = ['nps' => $nps, 'nps_em' => $nps === null ? null : ((string) $p['nps'] === (string) $nps && $p['nps_em'] ? $p['nps_em'] : $agora)];
        $d += $flag('avaliacao_google_pedida', 'avaliacao_pedida_em');
        $d += $flag('avaliacao_google_recebida', 'avaliacao_recebida_em');
        $d += $flag('foto_ambiente_recebida', 'foto_recebida_em');
        $d['foto_ambiente_pedida'] = post_bool('foto_ambiente_pedida');
        // Recebida implica pedida
        if ($d['avaliacao_google_recebida'] && !$d['avaliacao_google_pedida']) {
            $d['avaliacao_google_pedida'] = 1;
            $d['avaliacao_pedida_em'] = $p['avaliacao_pedida_em'] ?? $agora;
        }
        if ($d['foto_ambiente_recebida']) {
            $d['foto_ambiente_pedida'] = 1;
        }
        PedidoRepository::atualizar($id, $d);
        Auditoria::registrar('pedido_pos_montagem', 'pedidos', $id, array_intersect_key($d, array_flip(['nps', 'avaliacao_google_pedida', 'avaliacao_google_recebida', 'foto_ambiente_pedida', 'foto_ambiente_recebida'])));
        PosVenda::concluirTarefasRegistradas($id);
        Retorno::ok('Pós-montagem registrada.', $voltar);
    }

    /** POST (ficha da oportunidade, venda anterior à Etapa 9): cria o pedido à mão. */
    public static function criar(int $oportunidadeId): void
    {
        $op = OportunidadeRepository::buscar($oportunidadeId);
        if (!$op) {
            Retorno::erro('Oportunidade não encontrada.', '/pedidos', 404);
        }
        if ($op['etapa_tipo'] !== 'ganho' || $op['data_venda'] === null) {
            Retorno::erro('Só venda fechada tem pedido.', "/oportunidades/$oportunidadeId");
        }
        PosVenda::criarPedido($oportunidadeId, (string) $op['data_venda']);
        $p = PedidoRepository::daOportunidadeSistema($oportunidadeId);
        try {
            Automacoes::aoAtualizarOportunidade($oportunidadeId); // a recompra passa a esperar a montagem
        } catch (Throwable $e) {
            Log::erro('Falha nas automações ao criar pedido', ['oportunidade' => $oportunidadeId, 'msg' => $e->getMessage()]);
        }
        Retorno::ok('Pedido criado.', '/pedidos/' . (int) $p['id'], ['pedido_id' => (int) $p['id']]);
    }

    // ------------------------------------------------------------------ assistência técnica

    public static function abrirAssistencia(int $id): void
    {
        $p = self::pedido($id);
        $voltar = "/pedidos/$id";
        $tipo = post_texto('tipo', 20);
        $descricao = post_texto('descricao', 2000);
        if (!isset(PedidoRepository::TIPOS_ASSISTENCIA[$tipo])) {
            Retorno::erro('Escolha o tipo da assistência.', $voltar, 422, ['exige' => ['tipo']]);
        }
        if ($descricao === '') {
            Retorno::erro('Descreva o que precisa ser feito.', $voltar, 422, ['exige' => ['descricao']]);
        }
        if ($p['cancelado_em'] !== null) {
            Retorno::erro('Este pedido foi cancelado junto com a venda.', $voltar);
        }
        $aid = PedidoRepository::criarAssistencia($id, $tipo, $descricao, (int) Auth::id());
        Auditoria::registrar('assistencia_aberta', 'assistencias', $aid, ['pedido' => $id, 'tipo' => $tipo]);
        Retorno::ok('Assistência aberta. Agende o atendimento pelo botão "Agendar".', $voltar, ['assistencia_id' => $aid]);
    }

    public static function resolverAssistencia(int $id): void
    {
        $a = PedidoRepository::assistencia($id);
        if (!$a) {
            Retorno::erro('Assistência não encontrada.', '/pedidos', 404);
        }
        $voltar = '/pedidos/' . (int) $a['pedido_id'];
        if ($a['status'] === 'resolvida') {
            Retorno::erro('Esta assistência já foi resolvida.', $voltar);
        }
        $resolucao = post_texto('resolucao', 2000);
        if ($resolucao === '') {
            Retorno::erro('Conte o que foi feito para resolver.', $voltar, 422, ['exige' => ['resolucao']]);
        }
        PedidoRepository::atualizarAssistencia($id, ['status' => 'resolvida', 'resolvida_em' => agora_utc(), 'resolucao' => $resolucao, 'resolvida_por' => (int) Auth::id()]);
        // Visita futura da assistência já resolvida perde o sentido: cancela e tira a tarefa de confirmação
        $futuros = Db::todas("SELECT id FROM compromissos WHERE assistencia_id = ? AND status = 'agendado' AND inicio > ?", [$id, agora_utc()]);
        foreach ($futuros as $cf) {
            Db::q("UPDATE compromissos SET status = 'cancelado', status_em = ?, status_por = ? WHERE id = ? AND status = 'agendado'",
                [agora_utc(), (int) Auth::id(), (int) $cf['id']]);
            PosVenda::confirmacaoDoCompromisso((int) $cf['id']);
        }
        Auditoria::registrar('assistencia_resolvida', 'assistencias', $id, ['pedido' => (int) $a['pedido_id'], 'compromissos_cancelados' => count($futuros)]);
        Retorno::ok('Assistência resolvida.', $voltar);
    }

    public static function reabrirAssistencia(int $id): void
    {
        $a = PedidoRepository::assistencia($id);
        if (!$a) {
            Retorno::erro('Assistência não encontrada.', '/pedidos', 404);
        }
        $voltar = '/pedidos/' . (int) $a['pedido_id'];
        if ($a['status'] !== 'resolvida') {
            Retorno::erro('Esta assistência não está resolvida.', $voltar);
        }
        $tem = (bool) Db::valor("SELECT 1 FROM compromissos WHERE assistencia_id = ? AND status = 'agendado' LIMIT 1", [$id]);
        PedidoRepository::atualizarAssistencia($id, ['status' => $tem ? 'agendada' : 'aberta', 'resolvida_em' => null, 'resolvida_por' => null]);
        Auditoria::registrar('assistencia_reaberta', 'assistencias', $id, ['pedido' => (int) $a['pedido_id']]);
        Retorno::ok('Assistência reaberta.', $voltar);
    }

    private static function pedido(int $id): array
    {
        $p = PedidoRepository::buscar($id);
        if (!$p) {
            if (Retorno::ajax()) {
                Resposta::json(['ok' => false, 'erro' => 'Pedido não encontrado.'], 404);
            }
            View::erro(404, 'Pedido não encontrado', 'Ele não existe ou não é de um lead seu.');
            exit;
        }
        return $p;
    }
}

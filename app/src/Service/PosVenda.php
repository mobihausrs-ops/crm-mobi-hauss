<?php
// Etapa 9: regras de pós-venda e agenda. Tudo idempotente (tarefa automática = chave única; notificação = chave única),
// então rodar o cron duas vezes seguidas, ou ao mesmo tempo que a tela, não duplica nada.
// Não usa o escopo do perfil (roda também no cron, sem usuário): as consultas aqui são diretas.
//
// Regras:
// - Venda fechada (etapa tipo ganho) a partir de posvenda_inicio → cria o pedido (status Contrato, data do contrato =
//   data da venda). Venda desfeita ou cancelada → pedido marcado cancelado_em (não é apagado); voltou a ser venda → reativa.
// - Compromisso agendado com lead → tarefa "Confirmar ..." para o vendedor do lead, vencendo às 9h do dia anterior
//   (ou agora, se já passou). Remarcou → a tarefa antiga é cancelada e sai outra; cancelado/realizado → cancelada.
// - Pedido com prazo prometido em até 7 dias e ainda antes de Pronto, e pedido atrasado (prazo passou sem Entregue)
//   → notificação ao vendedor do lead e aos gestores (uma por pedido, por prazo e por pessoa).
// - Pedido Montado (ou Concluído) → tarefas de pedir NPS, avaliação no Google e foto do ambiente; a recompra de
//   +180 dias da Etapa 3 passa a contar da data de montagem (Automacoes::aoAtualizarOportunidade).
declare(strict_types=1);

final class PosVenda
{
    public const TAREFAS_POS_MONTAGEM = [
        'nps' => ['posmont_nps', 'Pedir nota de 0 a 10 (NPS)', 'Pergunte ao cliente, de 0 a 10, quanto ele recomendaria a Mobi Hauss e registre a nota no pedido.'],
        'google' => ['posmont_google', 'Pedir avaliação no Google', 'Envie o link de avaliação do Google ao cliente e marque no pedido quando ele avaliar.'],
        'foto' => ['posmont_foto', 'Pedir foto do ambiente pronto', 'Peça ao cliente uma foto do ambiente montado (pode virar criativo de anúncio) e marque no pedido quando receber.'],
    ];
    private const STATUS_MONTADO = ['montado', 'concluido'];

    // ------------------------------------------------------------------ pedido criado pela venda

    /**
     * Cria, cancela ou reativa o pedido conforme a etapa da oportunidade. Chamado por Automacoes::aoAtualizarOportunidade
     * (mover etapa, salvar proposta e cron). Devolve 1 se criou um pedido.
     */
    public static function aoAtualizarOportunidade(int $id): int
    {
        $o = Db::linha(
            'SELECT o.id, o.data_venda, o.fechado_em, o.excluido_em, e.tipo AS etapa_tipo FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.id = ?',
            [$id]
        );
        if (!$o || $o['excluido_em'] !== null) {
            return 0;
        }
        $pedido = PedidoRepository::daOportunidadeSistema($id);
        if ($o['etapa_tipo'] === 'ganho' && $o['data_venda'] !== null) {
            if ($pedido === null) {
                $inicio = (string) ConfiguracaoRepository::get('posvenda_inicio', '');
                if ($inicio === '' || $o['fechado_em'] === null || $o['fechado_em'] < $inicio) {
                    return 0; // venda anterior à Etapa 9: o gestor cria o pedido pela ficha, se quiser
                }
                return self::criarPedido($id, (string) $o['data_venda']) ? 1 : 0;
            }
            if ($pedido['cancelado_em'] !== null) {
                PedidoRepository::atualizar((int) $pedido['id'], ['cancelado_em' => null]);
                Auditoria::registrar('pedido_reativado', 'pedidos', (int) $pedido['id'], ['oportunidade' => $id]);
                self::posMontagem((int) $pedido['id']);
            }
            return 0;
        }
        if ($pedido !== null && $pedido['cancelado_em'] === null) {
            PedidoRepository::atualizar((int) $pedido['id'], ['cancelado_em' => agora_utc()]);
            self::cancelarTarefasPosMontagem((int) $pedido['id']);
            Auditoria::registrar('pedido_cancelado', 'pedidos', (int) $pedido['id'], ['oportunidade' => $id, 'etapa_tipo' => $o['etapa_tipo']]);
        }
        return 0;
    }

    /** Cria o pedido da oportunidade (uma vez só: chave única por oportunidade). Devolve true se criou. */
    public static function criarPedido(int $oportunidadeId, ?string $dataContrato): bool
    {
        $st = Db::q(
            "INSERT INTO pedidos (oportunidade_id, status, data_contrato, criado_em, atualizado_em) VALUES (?, 'contrato', ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = id",
            [$oportunidadeId, $dataContrato, agora_utc(), agora_utc()]
        );
        if ($st->rowCount() !== 1) {
            return false;
        }
        Auditoria::registrar('pedido_criado', 'pedidos', Db::ultimoId(), ['oportunidade' => $oportunidadeId]);
        return true;
    }

    // ------------------------------------------------------------------ status do pedido

    /**
     * Muda o status do pedido (Kanban de pós-venda ou ficha do pedido). Entregue/Montado/Concluído sem data preenchem
     * a data de hoje (fuso da loja); a pessoa corrige na ficha do pedido se precisar.
     */
    public static function mudarStatus(array $pedido, string $novo): void
    {
        if (!isset(PedidoRepository::STATUS[$novo])) {
            throw new ErroValidacao('Status do pedido inválido.');
        }
        if ($pedido['cancelado_em'] !== null) {
            throw new ErroValidacao('Este pedido foi cancelado junto com a venda.');
        }
        if ($novo === $pedido['status']) {
            return;
        }
        $ordem = array_keys(PedidoRepository::STATUS);
        $pos = array_search($novo, $ordem, true);
        $hoje = Periodo::hojeLocal();
        $d = ['status' => $novo];
        if ($pos >= array_search('entregue', $ordem, true) && $pedido['data_entrega'] === null) {
            $d['data_entrega'] = $hoje;
        }
        if ($pos >= array_search('montado', $ordem, true)) {
            if ($pedido['data_montagem'] === null) {
                $d['data_montagem'] = $hoje;
            }
            if ($pedido['montado_em'] === null) {
                $d['montado_em'] = agora_utc();
            }
        }
        Db::transacao(static function () use ($pedido, $d): void {
            $agora = Db::valor('SELECT status FROM pedidos WHERE id = ? FOR UPDATE', [(int) $pedido['id']]);
            if ($agora !== $pedido['status']) {
                throw new ErroValidacao('Outra pessoa mudou este pedido agora há pouco. Atualize a tela e tente de novo.');
            }
            PedidoRepository::atualizar((int) $pedido['id'], $d);
        });
        Auditoria::registrar('pedido_status', 'pedidos', (int) $pedido['id'], ['de' => $pedido['status'], 'para' => $novo] + array_diff_key($d, ['status' => 1]));
        self::depoisDeMudar((int) $pedido['id']);
    }

    /** Depois de salvar status ou datas: tarefas da pós-montagem e recompra contada da montagem. */
    public static function depoisDeMudar(int $pedidoId): void
    {
        $p = Db::linha('SELECT id, oportunidade_id, status FROM pedidos WHERE id = ?', [$pedidoId]);
        if (!$p) {
            return;
        }
        if (in_array($p['status'], self::STATUS_MONTADO, true)) {
            self::posMontagem($pedidoId);
        } else {
            self::cancelarTarefasPosMontagem($pedidoId);
        }
        try {
            Automacoes::aoAtualizarOportunidade((int) $p['oportunidade_id']);
        } catch (Throwable $e) {
            Log::erro('Falha nas automações depois do pedido', ['pedido' => $pedidoId, 'msg' => $e->getMessage()]);
        }
    }

    /** Tarefas de pós-montagem (NPS, Google, foto) para o vendedor do lead. Devolve quantas criou. */
    public static function posMontagem(int $pedidoId): int
    {
        $p = Db::linha(
            'SELECT p.id, p.status, p.data_montagem, p.cancelado_em, p.nps, p.avaliacao_google_pedida, p.foto_ambiente_pedida,
                    o.id AS oportunidade_id, o.vendedor_id, o.excluido_em
             FROM pedidos p JOIN oportunidades o ON o.id = p.oportunidade_id WHERE p.id = ?',
            [$pedidoId]
        );
        if (!$p || $p['excluido_em'] !== null || $p['cancelado_em'] !== null || $p['data_montagem'] === null
            || !in_array($p['status'], self::STATUS_MONTADO, true)) {
            return 0;
        }
        // Vence às 9h (horário da loja) do dia seguinte à montagem; se já passou, vence agora
        $vence = Automacoes::localParaUtc((new DateTimeImmutable((string) $p['data_montagem']))->modify('+1 day')->format('Y-m-d'), '09:00');
        if ($vence < agora_utc()) {
            $vence = agora_utc();
        }
        $link = trim((string) ConfiguracaoRepository::get('posvenda_link_google', ''));
        $n = 0;
        // O que já foi registrado no pedido não vira tarefa de novo
        $feito = ['nps' => $p['nps'] !== null, 'google' => (int) $p['avaliacao_google_pedida'] === 1, 'foto' => (int) $p['foto_ambiente_pedida'] === 1];
        $usuario = $p['vendedor_id'] !== null ? (int) $p['vendedor_id'] : null;
        foreach (self::TAREFAS_POS_MONTAGEM as $k => [$automacao, $titulo, $descricao]) {
            if (!empty($feito[$k])) {
                continue;
            }
            $chave = 'posmont:' . $pedidoId . ':' . $k;
            // Pedido que voltou de Montado e foi montado de novo: reabre a tarefa que o sistema tinha cancelado
            if (TarefaRepository::reativarAutomatica($chave, $usuario, $vence)) {
                $n++;
                continue;
            }
            if ($k === 'google') {
                $descricao .= $link !== '' ? ' Link: ' . $link : ' O link ainda não foi cadastrado (Configurações > Pós-venda, perfil gestor).';
            }
            $n += (int) TarefaRepository::criarAutomatica([
                'oportunidade_id' => (int) $p['oportunidade_id'],
                'usuario_id' => $usuario,
                'titulo' => $titulo, 'descricao' => $descricao, 'tipo' => 'pos_venda', 'vence_em' => $vence,
                'automacao' => $automacao, 'chave_automacao' => $chave,
            ]);
        }
        return $n;
    }

    /** Registro feito no pedido (nota, avaliação pedida, foto pedida) conclui a tarefa pendente correspondente. */
    public static function concluirTarefasRegistradas(int $pedidoId): int
    {
        $p = Db::linha('SELECT nps, avaliacao_google_pedida, foto_ambiente_pedida FROM pedidos WHERE id = ?', [$pedidoId]);
        if (!$p) {
            return 0;
        }
        $chaves = [];
        if ($p['nps'] !== null) {
            $chaves[] = 'posmont:' . $pedidoId . ':nps';
        }
        if ((int) $p['avaliacao_google_pedida'] === 1) {
            $chaves[] = 'posmont:' . $pedidoId . ':google';
        }
        if ((int) $p['foto_ambiente_pedida'] === 1) {
            $chaves[] = 'posmont:' . $pedidoId . ':foto';
        }
        if (!$chaves) {
            return 0;
        }
        $marc = implode(',', array_fill(0, count($chaves), '?'));
        return Db::q(
            "UPDATE tarefas SET concluida_em = ? WHERE chave_automacao IN ($marc) AND concluida_em IS NULL AND cancelada_em IS NULL",
            array_merge([agora_utc()], $chaves)
        )->rowCount();
    }

    public static function cancelarTarefasPosMontagem(int $pedidoId): int
    {
        return Db::q(
            "UPDATE tarefas SET cancelada_em = ? WHERE chave_automacao LIKE ? AND concluida_em IS NULL AND cancelada_em IS NULL",
            [agora_utc(), 'posmont:' . $pedidoId . ':%']
        )->rowCount();
    }

    /** Tarefa automática concluída: "Pedir avaliação" e "Pedir foto" marcam o pedido como pedido. */
    public static function aoConcluirTarefa(int $tarefaId): void
    {
        $chave = (string) Db::valor('SELECT chave_automacao FROM tarefas WHERE id = ?', [$tarefaId]);
        if (!preg_match('/^posmont:(\d+):(google|foto)$/', $chave, $m)) {
            return;
        }
        $pedidoId = (int) $m[1];
        if ($m[2] === 'google') {
            Db::q('UPDATE pedidos SET avaliacao_google_pedida = 1, avaliacao_pedida_em = COALESCE(avaliacao_pedida_em, ?) WHERE id = ?', [agora_utc(), $pedidoId]);
        } else {
            Db::q('UPDATE pedidos SET foto_ambiente_pedida = 1 WHERE id = ?', [$pedidoId]);
        }
    }

    // ------------------------------------------------------------------ agenda: confirmação 1 dia antes

    /**
     * Garante a tarefa de confirmação do compromisso (ou cancela, se não cabe mais). Devolve true se criou.
     * Só para compromisso agendado, com lead e ainda por acontecer.
     */
    public static function confirmacaoDoCompromisso(int $compromissoId): bool
    {
        $c = Db::linha(
            'SELECT cp.id, cp.tipo, cp.inicio, cp.status, cp.endereco, cp.oportunidade_id, o.vendedor_id, o.excluido_em
             FROM compromissos cp LEFT JOIN oportunidades o ON o.id = cp.oportunidade_id WHERE cp.id = ?',
            [$compromissoId]
        );
        $prefixo = 'comp_conf:' . $compromissoId . ':';
        if (!$c || $c['status'] !== 'agendado' || $c['oportunidade_id'] === null || $c['excluido_em'] !== null || $c['inicio'] <= agora_utc()) {
            self::cancelarConfirmacoes($prefixo, null);
            return false;
        }
        $chave = $prefixo . str_replace([' ', ':', '-'], '', (string) $c['inicio']);
        self::cancelarConfirmacoes($prefixo, $chave); // remarcado: a confirmação do horário antigo perde o sentido
        $local = (new DateTimeImmutable((string) $c['inicio'], new DateTimeZone('UTC')))->setTimezone(fuso_exibicao());
        $vence = Automacoes::localParaUtc($local->modify('-1 day')->format('Y-m-d'), '09:00');
        if ($vence < agora_utc()) {
            $vence = agora_utc();
        }
        $tipo = CompromissoRepository::TIPOS[$c['tipo']] ?? 'Compromisso';
        $desc = 'Confirmar com o cliente pelo celular. Compromisso: ' . $tipo . ' em ' . $local->format('d/m/Y \à\s H:i') . '.';
        if ($c['endereco']) {
            $desc .= ' Endereço: ' . $c['endereco'] . '.';
        }
        $usuario = $c['vendedor_id'] !== null ? (int) $c['vendedor_id'] : null;
        // Voltou para um horário que já teve confirmação (remarcou e desfez) ou foi cancelado e reagendado:
        // reabre a tarefa que o próprio sistema cancelou (a chave única impede criar outra)
        if (TarefaRepository::reativarAutomatica($chave, $usuario, $vence)) {
            return true;
        }
        return TarefaRepository::criarAutomatica([
            'oportunidade_id' => (int) $c['oportunidade_id'],
            'usuario_id' => $usuario,
            'titulo' => 'Confirmar ' . mb_strtolower($tipo) . ' de ' . $local->format('d/m \à\s H:i'),
            'descricao' => $desc, 'tipo' => 'confirmacao', 'vence_em' => $vence,
            'automacao' => 'confirmacao', 'chave_automacao' => $chave,
        ]);
    }

    private static function cancelarConfirmacoes(string $prefixo, ?string $exceto): int
    {
        $sql = 'UPDATE tarefas SET cancelada_em = ? WHERE chave_automacao LIKE ? AND concluida_em IS NULL AND cancelada_em IS NULL';
        $p = [agora_utc(), $prefixo . '%'];
        if ($exceto !== null) {
            $sql .= ' AND chave_automacao <> ?';
            $p[] = $exceto;
        }
        return Db::q($sql, $p)->rowCount();
    }

    // ------------------------------------------------------------------ cron

    /** Rede de segurança do cron (a cada 5 min). Devolve o resumo. */
    public static function executar(): array
    {
        $r = ['posvenda_pedidos' => 0, 'posvenda_confirmacoes' => 0, 'posvenda_alertas' => 0, 'posvenda_tarefas' => 0];
        // Vendas recentes sem pedido (ex.: a requisição caiu depois de mover a etapa)
        $inicio = (string) ConfiguracaoRepository::get('posvenda_inicio', '');
        if ($inicio !== '') {
            foreach (Db::todas(
                "SELECT o.id FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id LEFT JOIN pedidos p ON p.oportunidade_id = o.id
                 WHERE e.tipo = 'ganho' AND o.data_venda IS NOT NULL AND o.excluido_em IS NULL AND o.fechado_em >= ? AND p.id IS NULL LIMIT 500",
                [$inicio]
            ) as $l) {
                $r['posvenda_pedidos'] += self::aoAtualizarOportunidade((int) $l['id']);
            }
        }
        // Confirmações: compromissos agendados com lead nos próximos 60 dias
        foreach (Db::todas(
            "SELECT cp.id FROM compromissos cp JOIN oportunidades o ON o.id = cp.oportunidade_id
             WHERE cp.status = 'agendado' AND cp.inicio > ? AND cp.inicio < ? AND o.excluido_em IS NULL LIMIT 2000",
            [agora_utc(), gmdate('Y-m-d H:i:s', time() + 60 * 86400)]
        ) as $l) {
            $r['posvenda_confirmacoes'] += (int) self::confirmacaoDoCompromisso((int) $l['id']);
        }
        // Confirmação pendente de compromisso que deixou de estar agendado
        Db::q(
            "UPDATE tarefas t JOIN compromissos cp ON t.chave_automacao LIKE CONCAT('comp_conf:', cp.id, ':%')
             SET t.cancelada_em = ?
             WHERE t.automacao = 'confirmacao' AND cp.status <> 'agendado' AND t.concluida_em IS NULL AND t.cancelada_em IS NULL",
            [agora_utc()]
        );
        // Pós-montagem: pedidos montados nos últimos 30 dias sem as tarefas (e a recompra a partir da montagem)
        foreach (Db::todas(
            "SELECT p.id, p.oportunidade_id, p.montado_em FROM pedidos p
             WHERE p.status IN ('montado','concluido') AND p.cancelado_em IS NULL AND p.data_montagem IS NOT NULL AND p.montado_em >= ? LIMIT 500",
            [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]
        ) as $l) {
            $r['posvenda_tarefas'] += self::posMontagem((int) $l['id']);
            if ($l['montado_em'] >= gmdate('Y-m-d H:i:s', time() - 2 * 86400)) {
                $r['posvenda_tarefas'] += Automacoes::aoAtualizarOportunidade((int) $l['oportunidade_id']);
            }
        }
        $r['posvenda_alertas'] = self::alertasPedidos();
        return $r;
    }

    /** Notificações de prazo: a 7 dias sem Pronto e atrasado. Chave por pedido + prazo + pessoa. */
    public static function alertasPedidos(?string $hoje = null): int
    {
        $hoje ??= Periodo::hojeLocal();
        $limite = (new DateTimeImmutable($hoje))->modify('+' . PedidoRepository::DIAS_ALERTA_PRAZO . ' days')->format('Y-m-d');
        $linhas = Db::todas(
            "SELECT p.id, p.numero, p.status, p.prazo_entrega, p.cancelado_em, o.id AS oportunidade_id, o.vendedor_id, c.nome
             FROM pedidos p JOIN oportunidades o ON o.id = p.oportunidade_id JOIN contatos c ON c.id = o.contato_id
             WHERE p.cancelado_em IS NULL AND o.excluido_em IS NULL AND p.prazo_entrega IS NOT NULL AND p.prazo_entrega <= ?
               AND p.status IN ('contrato','em_producao','pronto') LIMIT 2000",
            [$limite]
        );
        $gestores = array_map(static fn($g) => (int) $g['id'], Automacoes::gestores());
        $n = 0;
        foreach ($linhas as $p) {
            $sit = PedidoRepository::situacaoPrazo($p, $hoje);
            if ($sit === null) {
                continue;
            }
            $quem = $gestores;
            if ($p['vendedor_id'] !== null && (int) Db::valor('SELECT ativo FROM usuarios WHERE id = ?', [(int) $p['vendedor_id']]) === 1) {
                $quem[] = (int) $p['vendedor_id'];
            }
            $rotulo = 'Pedido ' . ($p['numero'] ? 'nº ' . $p['numero'] : '#' . $p['id']) . ' de ' . $p['nome'];
            $prazo = date('d/m/Y', strtotime((string) $p['prazo_entrega']));
            $texto = $sit === 'atrasado'
                ? $rotulo . ' está atrasado: o prazo de entrega era ' . $prazo . '.'
                : $rotulo . ': prazo de entrega em ' . $prazo . ' e ainda não está Pronto.';
            foreach (array_unique($quem) as $u) {
                $n += (int) NotificacaoRepository::criar(
                    $u, $sit === 'atrasado' ? 'pedido_atrasado' : 'pedido_prazo', $texto, '/pedidos/' . $p['id'],
                    ($sit === 'atrasado' ? 'ped_atraso:' : 'ped_prazo:') . $p['id'] . ':' . $p['prazo_entrega'] . ':' . $u, (int) $p['oportunidade_id']
                );
            }
        }
        return $n;
    }
}

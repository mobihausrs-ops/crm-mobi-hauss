<?php
// Etapa 9: regras de pós-venda e agenda. Tudo idempotente (tarefa automática = chave única; notificação = chave única),
// então rodar o cron duas vezes seguidas, ou ao mesmo tempo que a tela, não duplica nada.
// Não usa o escopo do perfil (roda também no cron, sem usuário): as consultas aqui são diretas.
//
// Regras:
// - Venda fechada (etapa tipo ganho) a partir de posvenda_inicio → cria o pedido (status Contrato, data do contrato =
//   data da venda). Venda desfeita ou cancelada → pedido marcado cancelado_em (não é apagado); voltou a ser venda → reativa.
// - Venda desfeita (ajuste da usuária, 08/12/2026): junto com o pedido, os compromissos FUTUROS e ainda agendados ligados
//   a ele são cancelados (status_motivo), as confirmações deles também, e sai uma tarefa "Avisar cliente e montador do
//   cancelamento" (uma por cancelamento). Pedido Em produção ou Pronto: a mudança de etapa só passa com confirmação
//   (OportunidadeService::moverEtapa + avisoAoDesfazer). Venda refeita reativa o pedido; os compromissos não voltam.
// - Venda reaberta (correção da venda fechada, decisão da usuária): da etapa ganho a oportunidade só vai para a etapa do
//   tipo cancelado; para corrigir um lançamento, o gestor usa "Reabrir venda" (OportunidadeService::reabrirVenda), que
//   cancela o pedido e os compromissos futuros como a venda desfeita (cancelarNaReabertura) e volta para uma etapa aberta.
// - Responsável das tarefas automáticas daqui (aviso de cancelamento, confirmação, pós-montagem): o vendedor do lead;
//   lead sem vendedor → gestor (responsavelTarefa).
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
    /** Pedido já na fábrica: desfazer a venda pede confirmação (aviso ao gestor ou a quem mover a etapa). */
    public const STATUS_AVISO_DESFAZER = ['em_producao', 'pronto'];
    /** Tipos de compromisso da mesma oportunidade que caem junto com a venda (além dos ligados ao pedido e às assistências). */
    public const TIPOS_CANCELADOS_COM_VENDA = ['entrega', 'montagem', 'medicao', 'assistencia'];

    // ------------------------------------------------------------------ pedido criado pela venda

    /**
     * Cria, cancela ou reativa o pedido conforme a etapa da oportunidade. Chamado por Automacoes::aoAtualizarOportunidade
     * (mover etapa, salvar proposta e cron). Devolve 1 se criou um pedido.
     */
    public static function aoAtualizarOportunidade(int $id): int
    {
        $o = Db::linha(
            'SELECT o.id, o.data_venda, o.fechado_em, o.excluido_em, o.cancelado_em, o.motivo_cancelamento_id, e.tipo AS etapa_tipo, e.nome AS etapa_nome
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.id = ?',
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
            self::cancelarPedidoDaVenda($pedido, $o);
        }
        return 0;
    }

    /**
     * Venda desfeita (a oportunidade saiu da etapa ganho para qualquer outra: aberta, perdido, não qualificado ou cancelado):
     * marca o pedido cancelado, cancela os compromissos futuros ligados a ele e cria a tarefa de aviso. Tudo numa
     * transação com o pedido travado: duas chamadas ao mesmo tempo (tela e cron) cancelam uma vez só.
     */
    private static function cancelarPedidoDaVenda(array $pedido, array $o, ?string $motivoReabertura = null): ?array
    {
        $pedidoId = (int) $pedido['id'];
        $opId = (int) $o['id'];
        $usuario = Auth::id();
        if ($motivoReabertura !== null) {
            $motivo = $motivoReabertura;
        } elseif ($o['etapa_tipo'] === 'cancelado') {
            $motivoLista = $o['motivo_cancelamento_id'] !== null ? Db::valor('SELECT valor FROM listas WHERE id = ?', [(int) $o['motivo_cancelamento_id']]) : null;
            $motivo = 'Venda cancelada' . ($o['cancelado_em'] ? ' em ' . data_br((string) $o['cancelado_em'], 'd/m/Y') : '') . ($motivoLista ? ' (motivo: ' . $motivoLista . ')' : '') . '.';
        } else {
            $motivo = 'Venda desfeita: a oportunidade foi para a etapa "' . $o['etapa_nome'] . '".';
        }
        $motivo = mb_substr($motivo, 0, 255);
        $fazer = static function () use ($pedidoId, $opId, $motivo, $usuario): ?array {
            $p = Db::linha('SELECT id, status, montador, cancelado_em FROM pedidos WHERE id = ? FOR UPDATE', [$pedidoId]);
            if (!$p || $p['cancelado_em'] !== null) {
                return null; // outra execução já cancelou
            }
            $agora = agora_utc();
            PedidoRepository::atualizar($pedidoId, ['cancelado_em' => $agora]);
            $comps = self::compromissosDaVenda($pedidoId, $opId, true);
            foreach ($comps as $c) {
                CompromissoRepository::atualizar((int) $c['id'], ['status' => 'cancelado', 'status_em' => $agora, 'status_por' => $usuario, 'status_motivo' => $motivo]);
            }
            $tarefa = self::tarefaAvisoCancelamento($pedidoId, $opId, $agora, $comps, $p['montador'] !== null ? (string) $p['montador'] : '', $motivo);
            return ['status' => $p['status'], 'compromissos' => $comps, 'tarefa' => $tarefa];
        };
        $r = Db::pdo()->inTransaction() ? $fazer() : Db::transacao($fazer);
        if ($r === null) {
            return null;
        }
        $codigo = $motivoReabertura !== null ? 'venda_reaberta' : 'venda_desfeita';
        self::cancelarTarefasPosMontagem($pedidoId);
        foreach ($r['compromissos'] as $c) {
            try {
                self::confirmacaoDoCompromisso((int) $c['id']); // cancela a tarefa de confirmação (status não é mais agendado)
                self::situacaoAssistencia((int) $c['id']);
            } catch (Throwable $e) {
                Log::erro('Falha ao cancelar a confirmação do compromisso', ['compromisso' => (int) $c['id'], 'msg' => $e->getMessage()]);
            }
            Auditoria::registrar('compromisso_status', 'compromissos', (int) $c['id'], ['de' => 'agendado', 'para' => 'cancelado', 'motivo' => $codigo, 'pedido' => $pedidoId]);
        }
        Auditoria::registrar('pedido_cancelado', 'pedidos', $pedidoId, [
            'oportunidade' => $opId, 'etapa_tipo' => $o['etapa_tipo'], 'status_pedido' => $r['status'], 'motivo' => $codigo,
            'compromissos_cancelados' => array_map(static fn($c) => (int) $c['id'], $r['compromissos']), 'tarefa_aviso' => $r['tarefa'],
        ]);
        return ['pedido' => $pedidoId, 'status' => (string) $r['status'], 'compromissos' => count($r['compromissos']), 'tarefa' => $r['tarefa']];
    }

    /**
     * Reabrir venda (só gestor; chamado por OportunidadeService::reabrirVenda dentro da transação da mudança de etapa):
     * cancela o pedido ativo da oportunidade e os compromissos futuros ligados a ele e cria a tarefa de aviso, como a
     * venda desfeita, com o motivo "Venda reaberta por ...". Devolve o resumo (pedido, status anterior, compromissos,
     * tarefa) ou null quando não havia pedido ativo (venda anterior à Etapa 9 ou pedido já cancelado).
     */
    public static function cancelarNaReabertura(int $oportunidadeId, string $motivo): ?array
    {
        $pedido = Db::linha('SELECT id, cancelado_em FROM pedidos WHERE oportunidade_id = ? FOR UPDATE', [$oportunidadeId]);
        if (!$pedido || $pedido['cancelado_em'] !== null) {
            return null;
        }
        $o = Db::linha('SELECT o.id, e.tipo AS etapa_tipo FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.id = ?', [$oportunidadeId]);
        return self::cancelarPedidoDaVenda($pedido, $o + ['etapa_nome' => '', 'cancelado_em' => null, 'motivo_cancelamento_id' => null], mb_substr($motivo, 0, 255));
    }

    /**
     * Resumo para a tela "Reabrir venda": pedido ativo (id, número, status) e quantos compromissos futuros serão cancelados.
     */
    public static function resumoReabertura(int $oportunidadeId): array
    {
        $p = Db::linha('SELECT id, numero, status, cancelado_em FROM pedidos WHERE oportunidade_id = ?', [$oportunidadeId]);
        if (!$p || $p['cancelado_em'] !== null) {
            return ['pedido' => null, 'compromissos' => 0];
        }
        return ['pedido' => $p, 'compromissos' => count(self::compromissosDaVenda((int) $p['id'], $oportunidadeId))];
    }

    /**
     * Responsável das tarefas automáticas da Etapa 9 (aviso de cancelamento, confirmação, pós-montagem). Decisão da
     * usuária (08/12/2026): o vendedor do lead (a atendente usa o perfil vendedor); lead sem vendedor → o gestor.
     * Com mais de um gestor ativo, a regra é fixa: o gestor que fez a ação (usuário logado com perfil gestor); quando
     * não há gestor na ação (cron, vendedor, webhook), o primeiro gestor ativo por id. Sem gestor ativo: sem responsável.
     */
    public static function responsavelTarefa(?int $vendedorId): ?int
    {
        if ($vendedorId !== null) {
            return $vendedorId;
        }
        $atual = Auth::id();
        if ($atual !== null && Db::valor("SELECT 1 FROM usuarios WHERE id = ? AND perfil = 'gestor' AND ativo = 1", [$atual])) {
            return $atual;
        }
        $g = Db::valor("SELECT MIN(id) FROM usuarios WHERE perfil = 'gestor' AND ativo = 1");
        return $g !== null ? (int) $g : null;
    }

    /**
     * Compromissos ligados à venda que ainda vão acontecer e estão agendados: os do pedido, os das assistências do pedido
     * e, da mesma oportunidade, os de entrega, montagem, medição e assistência. Passados e não agendados ficam de fora.
     */
    public static function compromissosDaVenda(int $pedidoId, int $oportunidadeId, bool $travar = false): array
    {
        $tipos = implode(',', array_map(static fn($t) => "'" . $t . "'", self::TIPOS_CANCELADOS_COM_VENDA));
        return Db::todas(
            "SELECT cp.id, cp.tipo, cp.inicio, cp.assistencia_id FROM compromissos cp
             WHERE cp.status = 'agendado' AND cp.inicio > ?
               AND (cp.pedido_id = ? OR cp.assistencia_id IN (SELECT a.id FROM assistencias a WHERE a.pedido_id = ?)
                    OR (cp.oportunidade_id = ? AND cp.tipo IN ($tipos)))
             ORDER BY cp.inicio, cp.id" . ($travar ? ' FOR UPDATE' : ''),
            [agora_utc(), $pedidoId, $pedidoId, $oportunidadeId]
        );
    }

    /**
     * Tarefa "Avisar cliente e montador do cancelamento" (uma por cancelamento: a chave leva o horário do cancelamento,
     * então desfazer de novo depois de refazer a venda cria outra). Vai para o vendedor do lead (sem vendedor: gestor).
     * Devolve o id da tarefa criada ou null se já existia.
     */
    private static function tarefaAvisoCancelamento(int $pedidoId, int $opId, string $canceladoEm, array $comps, string $montador, string $motivo): ?int
    {
        $vendedor = Db::valor('SELECT vendedor_id FROM oportunidades WHERE id = ?', [$opId]);
        $desc = $motivo . ' O pedido foi cancelado.';
        if ($comps) {
            $linhas = array_map(static fn($c) => '- ' . (CompromissoRepository::TIPOS[$c['tipo']] ?? $c['tipo']) . ' em ' . data_br((string) $c['inicio'], 'd/m/Y \à\s H:i'), $comps);
            $desc .= "\nCompromissos cancelados:\n" . implode("\n", $linhas);
        } else {
            $desc .= "\nNenhum compromisso futuro estava agendado.";
        }
        $desc .= "\n" . ($montador !== '' ? 'Montador do pedido: ' . $montador . '.' : 'Nenhum montador registrado no pedido.');
        $criou = TarefaRepository::criarAutomatica([
            'oportunidade_id' => $opId,
            'usuario_id' => self::responsavelTarefa($vendedor !== null ? (int) $vendedor : null),
            'titulo' => 'Avisar cliente e montador do cancelamento',
            'descricao' => $desc, 'tipo' => 'pos_venda',
            // Vence no fim do dia do cancelamento (horário da loja): entra em "Hoje", não nasce atrasada
            'vence_em' => Automacoes::localParaUtc((new DateTimeImmutable($canceladoEm, new DateTimeZone('UTC')))->setTimezone(fuso_exibicao())->format('Y-m-d'), '23:59'),
            'automacao' => 'venda_desfeita', 'chave_automacao' => 'venda_desfeita:' . $pedidoId . ':' . str_replace([' ', ':', '-'], '', $canceladoEm),
        ]);
        return $criou ? Db::ultimoId() : null;
    }

    /**
     * Aviso antes de desfazer a venda: pedido ativo Em produção ou Pronto. Devolve a mensagem (com o status do pedido e
     * quantos compromissos futuros serão cancelados) ou null quando não precisa confirmar.
     */
    public static function avisoAoDesfazer(int $oportunidadeId, bool $travar = false): ?string
    {
        $p = Db::linha('SELECT id, status, cancelado_em FROM pedidos WHERE oportunidade_id = ?' . ($travar ? ' FOR UPDATE' : ''), [$oportunidadeId]);
        if (!$p || $p['cancelado_em'] !== null || !in_array($p['status'], self::STATUS_AVISO_DESFAZER, true)) {
            return null;
        }
        $n = count(self::compromissosDaVenda((int) $p['id'], $oportunidadeId));
        $msg = 'O pedido desta venda está "' . (PedidoRepository::STATUS[$p['status']] ?? $p['status']) . '". Ao desfazer a venda, o pedido será cancelado';
        $msg .= $n > 0
            ? ' e ' . PainelFormato::plural($n, 'compromisso futuro ligado a ele (entrega, montagem, medição ou assistência) será cancelado', 'compromissos futuros ligados a ele (entrega, montagem, medição ou assistência) serão cancelados') . '.'
            : '. Não há compromissos futuros ligados a ele para cancelar.';
        return $msg . ' Será criada a tarefa "Avisar cliente e montador do cancelamento".';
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

    /** Tarefas de pós-montagem (NPS, Google, foto) para o vendedor do lead (sem vendedor: gestor). Devolve quantas criou. */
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
        $usuario = self::responsavelTarefa($p['vendedor_id'] !== null ? (int) $p['vendedor_id'] : null);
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

    /**
     * Tarefa reaberta (ressalva 12 da Etapa 9): "Pedir avaliação" e "Pedir foto" desmarcam o pedido, a não ser que a
     * avaliação ou a foto já tenham sido recebidas (aí o pedido continua marcado como pedido).
     */
    public static function aoReabrirTarefa(int $tarefaId): void
    {
        $chave = (string) Db::valor('SELECT chave_automacao FROM tarefas WHERE id = ?', [$tarefaId]);
        if (!preg_match('/^posmont:(\d+):(google|foto)$/', $chave, $m)) {
            return;
        }
        $pedidoId = (int) $m[1];
        if ($m[2] === 'google') {
            Db::q('UPDATE pedidos SET avaliacao_google_pedida = 0, avaliacao_pedida_em = NULL WHERE id = ? AND avaliacao_google_recebida = 0', [$pedidoId]);
        } else {
            Db::q('UPDATE pedidos SET foto_ambiente_pedida = 0 WHERE id = ? AND foto_ambiente_recebida = 0', [$pedidoId]);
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
        $usuario = self::responsavelTarefa($c['vendedor_id'] !== null ? (int) $c['vendedor_id'] : null); // sem vendedor: gestor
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

    /** Assistência fica "agendada" enquanto houver compromisso agendado para ela; senão volta para "aberta". */
    public static function situacaoAssistencia(int $compromissoId): void
    {
        $c = Db::linha('SELECT assistencia_id FROM compromissos WHERE id = ?', [$compromissoId]);
        if (!$c || $c['assistencia_id'] === null) {
            return;
        }
        $a = Db::linha('SELECT id, status FROM assistencias WHERE id = ?', [(int) $c['assistencia_id']]);
        if ($a && $a['status'] !== 'resolvida') {
            $tem = (bool) Db::valor("SELECT 1 FROM compromissos WHERE assistencia_id = ? AND status = 'agendado' LIMIT 1", [(int) $a['id']]);
            $novo = $tem ? 'agendada' : 'aberta';
            if ($novo !== $a['status']) {
                PedidoRepository::atualizarAssistencia((int) $a['id'], ['status' => $novo]);
            }
        }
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
        // Venda desfeita cujo pedido ficou ativo (a automação depois de mover a etapa falhou; com a volta para uma etapa
        // aberta, fechado_em fica vazio e a varredura de Automacoes não a pega). A mudança de etapa já foi confirmada.
        foreach (Db::todas(
            "SELECT p.oportunidade_id FROM pedidos p JOIN oportunidades o ON o.id = p.oportunidade_id JOIN etapas e ON e.id = o.etapa_id
             WHERE p.cancelado_em IS NULL AND o.excluido_em IS NULL AND (e.tipo <> 'ganho' OR o.data_venda IS NULL) LIMIT 500"
        ) as $l) {
            self::aoAtualizarOportunidade((int) $l['oportunidade_id']);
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
            // ressalva 13 da Etapa 9: parte das tarefas pendentes (idx_tarefas_pendentes) e acha o compromisso pela chave primária
            "UPDATE tarefas t JOIN compromissos cp
               ON cp.id = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(t.chave_automacao, ':', 2), ':', -1) AS UNSIGNED)
             SET t.cancelada_em = ?
             WHERE t.concluida_em IS NULL AND t.cancelada_em IS NULL AND t.automacao = 'confirmacao'
               AND t.chave_automacao LIKE 'comp\\_conf:%' AND cp.status <> 'agendado'",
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

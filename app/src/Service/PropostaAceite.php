<?php
// Lote 2 (v1.2.0), item 2.2: respostas do cliente pelo link da proposta.
// Aceitar: grava data, hora e IP, proposta = aceita, oportunidade vai para a etapa "Proposta aceita" (tipo aberta,
// marca_aceite = 1). NÃO fecha a venda e NÃO envia Purchase (só a etapa do tipo ganho gera Purchase, Conversoes).
// Avisa o vendedor (notificação) e cria a tarefa "Confirmar contrato e entrada". Pedir ajuste: grava o comentário,
// avisa o vendedor e cria tarefa. Nenhuma mensagem de WhatsApp é enviada. Tudo na auditoria e na linha do tempo.
declare(strict_types=1);

final class PropostaAceite
{
    /** Devolve null se deu certo, ou a situação que impediu (aceita, substituida, vencida, indisponivel). */
    public static function aceitar(array $p, string $ip, string $navegador): ?string
    {
        $opId = (int) $p['oportunidade_id'];
        $pid = (int) $p['id'];
        $impedimento = Db::transacao(static function () use ($opId, $pid, $ip, $navegador): ?string {
            Db::valor('SELECT id FROM oportunidades WHERE id = ? FOR UPDATE', [$opId]);
            $atual = Db::linha('SELECT * FROM propostas WHERE id = ? FOR UPDATE', [$pid]);
            $sit = $atual ? PropostaLink::situacao($atual) : 'indisponivel';
            if ($sit !== 'ok') {
                return $sit;
            }
            PropostaRepository::atualizar($pid, ['status' => 'aceita', 'aceite_em' => agora_utc(), 'aceite_ip' => $ip]);
            Db::q('INSERT INTO proposta_respostas (proposta_id, tipo, comentario, ip, navegador, criado_em) VALUES (?, ?, NULL, ?, ?, ?)', [$pid, 'aceite', $ip, $navegador, agora_utc()]);
            OportunidadeService::sincronizarOrcamento($opId);
            return null;
        });
        if ($impedimento !== null) {
            return $impedimento;
        }
        $versao = (int) $p['versao'];
        // Os follow-ups do orçamento perdem o sentido (o lembrete de validade cai sozinho: a proposta não está mais enviada)
        TarefaRepository::cancelarAutomaticas($opId, ['orcamento']);
        $etapa = self::moverParaAceita($opId, $versao);
        $vendedor = self::responsavel($p);
        TarefaRepository::criarAutomatica([
            'oportunidade_id' => $opId, 'usuario_id' => $vendedor,
            'titulo' => 'Confirmar contrato e entrada (proposta v' . $versao . ' aceita)',
            'descricao' => 'O cliente aceitou a proposta v' . $versao . ' pelo link em ' . data_br(agora_utc()) . '. Confirme o contrato e a entrada; a venda só fecha quando você mover para "Venda fechada".'
                . ($etapa === null ? '' : "\n" . $etapa),
            'tipo' => 'ligacao', 'vence_em' => agora_utc(), 'automacao' => 'proposta_aceita', 'chave_automacao' => 'aceite:' . $pid,
        ]);
        self::avisar($p, 'Cliente aceitou a proposta v' . $versao . ' pelo link. Confirme o contrato e a entrada.', 'aceite:' . $pid);
        self::anotar($opId, 'Cliente aceitou a proposta v' . $versao . ' pelo link (' . moeda($p['valor_final']) . ').' . ($etapa === null ? '' : ' ' . $etapa));
        Auditoria::registrar('proposta_aceita_online', 'propostas', $pid, ['oportunidade_id' => $opId, 'versao' => $versao, 'valor_final' => $p['valor_final'], 'ip' => $ip, 'etapa' => $etapa ?? 'movida'], null);
        return null;
    }

    /** Pedido de ajuste com comentário opcional. Devolve null se gravou, ou a situação que impediu. */
    public static function pedirAjuste(array $p, string $comentario, string $ip, string $navegador): ?string
    {
        $sit = PropostaLink::situacao($p);
        if ($sit !== 'ok') {
            return $sit;
        }
        $pid = (int) $p['id'];
        $opId = (int) $p['oportunidade_id'];
        $versao = (int) $p['versao'];
        $coment = $comentario !== '' ? $comentario : null;
        Db::q('INSERT INTO proposta_respostas (proposta_id, tipo, comentario, ip, navegador, criado_em) VALUES (?, ?, ?, ?, ?, ?)', [$pid, 'ajuste', $coment, $ip, $navegador, agora_utc()]);
        $rid = Db::ultimoId();
        TarefaRepository::criarAutomatica([
            'oportunidade_id' => $opId, 'usuario_id' => self::responsavel($p),
            'titulo' => 'Ajustar proposta v' . $versao . ' (pedido do cliente)',
            'descricao' => $coment !== null ? 'Comentário do cliente: ' . $coment : 'O cliente pediu ajuste sem comentário. Entre em contato.',
            'tipo' => 'follow_up', 'vence_em' => agora_utc(), 'automacao' => 'proposta_ajuste', 'chave_automacao' => 'ajuste:' . $rid,
        ]);
        self::avisar($p, 'Cliente pediu ajuste na proposta v' . $versao . '.', 'ajuste:' . $rid);
        self::anotar($opId, 'Cliente pediu ajuste na proposta v' . $versao . ' pelo link.' . ($coment !== null ? "\nComentário: " . $coment : ''));
        Auditoria::registrar('proposta_ajuste_online', 'propostas', $pid, ['oportunidade_id' => $opId, 'versao' => $versao, 'ip' => $ip, 'com_comentario' => $coment !== null], null);
        return null;
    }

    /** Respostas do cliente de uma proposta (ficha e página da proposta). */
    public static function respostas(int $propostaId): array
    {
        return Db::todas('SELECT tipo, comentario, ip, criado_em FROM proposta_respostas WHERE proposta_id = ? ORDER BY id DESC LIMIT 20', [$propostaId]);
    }

    /**
     * Leva a oportunidade para a etapa "Proposta aceita" do funil, só a partir de etapa aberta anterior a ela.
     * Movimento direto (sem usuário logado), aberta → aberta: não mexe em venda, motivos nem qualificação.
     * Devolve null se moveu, ou um aviso para o vendedor (ex.: lead fora do funil aberto).
     */
    private static function moverParaAceita(int $opId, int $versao): ?string
    {
        try {
            $op = Db::linha('SELECT o.id, o.funil_id, o.etapa_id, e.tipo, e.ordem FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.id = ?', [$opId]);
            $para = Db::linha('SELECT * FROM etapas WHERE funil_id = ? AND marca_aceite = 1 AND ativa = 1 ORDER BY ordem LIMIT 1', [(int) $op['funil_id']]);
            if (!$para) {
                return 'O funil não tem a etapa "Proposta aceita": mova o lead manualmente.';
            }
            if ((int) $op['etapa_id'] === (int) $para['id']) {
                return null;
            }
            if ($op['tipo'] !== 'aberta' || (int) $op['ordem'] > (int) $para['ordem']) {
                return 'O lead não estava numa etapa aberta antes de "Proposta aceita" e não foi movido: confira a etapa.';
            }
            $movido = Db::transacao(static function () use ($opId, $op, $para, $versao): bool {
                $agora = Db::valor('SELECT etapa_id FROM oportunidades WHERE id = ? FOR UPDATE', [$opId]);
                if ((int) $agora !== (int) $op['etapa_id']) {
                    return false;
                }
                OportunidadeRepository::atualizar($opId, ['etapa_id' => (int) $para['id'], 'etapa_alterada_em' => agora_utc()]);
                AnotacaoRepository::registrarEtapa($opId, (int) $op['etapa_id'], (int) $para['id'], null, 'proposta_aceita', 'Aceite online da proposta v' . $versao);
                return true;
            });
            if (!$movido) {
                return 'O lead mudou de etapa ao mesmo tempo e não foi movido: confira a etapa.';
            }
            Auditoria::registrar('etapa_alterada', 'oportunidades', $opId, ['de' => (int) $op['etapa_id'], 'para' => (int) $para['id'], 'origem' => 'aceite_online'], null);
            // Mesmos ganchos da mudança de etapa, menos a "primeira resposta" (quem moveu foi o cliente, não a loja).
            // Etapa aberta: Conversoes não gera Purchase (só etapa do tipo ganho).
            try {
                Automacoes::aoAtualizarOportunidade($opId);
            } catch (Throwable $e) {
                Log::erro('Falha nas automações após aceite online', ['oportunidade' => $opId, 'msg' => $e->getMessage()]);
            }
            Conversoes::aoAtualizar($opId);
            return null;
        } catch (Throwable $e) {
            Log::erro('Aceite online: falha ao mover etapa', ['oportunidade' => $opId, 'tipo' => get_class($e), 'msg' => $e->getMessage()]);
            return 'Não foi possível mover o lead para "Proposta aceita": mova manualmente.';
        }
    }

    private static function responsavel(array $p): ?int
    {
        $v = isset($p['vendedor_id']) && $p['vendedor_id'] !== null ? (int) $p['vendedor_id'] : 0;
        if ($v > 0 && (int) Db::valor('SELECT ativo FROM usuarios WHERE id = ?', [$v]) === 1) {
            return $v;
        }
        return VendedorPadrao::id() ?: null;
    }

    /** Notificação para o vendedor (ou, sem vendedor ativo, para os gestores). */
    private static function avisar(array $p, string $texto, string $chave): void
    {
        $opId = (int) $p['oportunidade_id'];
        $v = isset($p['vendedor_id']) && $p['vendedor_id'] !== null ? (int) $p['vendedor_id'] : 0;
        $ids = $v > 0 && (int) Db::valor('SELECT ativo FROM usuarios WHERE id = ?', [$v]) === 1
            ? [$v] : array_map(static fn($g) => (int) $g['id'], Automacoes::gestores());
        foreach ($ids as $u) {
            NotificacaoRepository::criar($u, 'proposta', $texto, '/oportunidades/' . $opId, $chave . ':' . $u, $opId);
        }
    }

    private static function anotar(int $opId, string $texto): void
    {
        $tipo = Db::valor("SELECT id FROM listas WHERE tipo = 'tipo_anotacao' AND valor = 'Nota' LIMIT 1");
        AnotacaoRepository::criar($opId, null, $tipo !== null ? (int) $tipo : null, $texto, null, false);
    }
}

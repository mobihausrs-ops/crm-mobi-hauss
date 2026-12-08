<?php
// Automações da Etapa 3. Tudo idempotente: cada tarefa/notificação automática tem uma chave única,
// então rodar o cron duas vezes seguidas não duplica nada.
// Não usa os filtros de perfil (roda no cron, sem usuário logado): as consultas aqui são diretas.
declare(strict_types=1);

final class Automacoes
{
    public const PADRAO = [
        'orcamento' => ['ativo' => true, 'dias' => [1, 3, 7, 15]],
        'atendimento' => ['ativo' => true, 'escalonar_min' => 30],
        'proposta_vencendo' => ['ativo' => true, 'dias' => 2],
        'parada' => ['ativo' => true, 'dias' => 5],
        'prazo_imovel' => ['ativo' => true, 'dias' => 30],
        'recompra' => ['ativo' => true, 'dias' => 180],
        'resumo_diario' => ['ativo' => true, 'hora' => '07:30'],
    ];
    /** Janela de busca dos leads sem atendimento (leads mais antigos que isso não entram no alerta). */
    public const JANELA_ATENDIMENTO_DIAS = 30;
    private const TIPOS_FECHADOS = ['ganho', 'perdido', 'nao_qualificado', 'cancelado'];

    private static ?array $cfg = null;

    public static function config(): array
    {
        if (self::$cfg === null) {
            $salvo = json_decode((string) ConfiguracaoRepository::get('automacoes', '{}'), true);
            $cfg = self::PADRAO;
            if (is_array($salvo)) {
                foreach ($cfg as $k => $v) {
                    if (isset($salvo[$k]) && is_array($salvo[$k])) {
                        $cfg[$k] = array_merge($v, array_intersect_key($salvo[$k], $v));
                    }
                }
            }
            self::$cfg = $cfg;
        }
        return self::$cfg;
    }

    public static function limparCache(): void
    {
        self::$cfg = null;
    }

    public static function minutosAlerta(): int
    {
        return max(1, (int) ConfiguracaoRepository::get('alerta_sem_atendimento_min', '10'));
    }

    // ------------------------------------------------------------ execução (cron)

    /** Roda todas as automações. Devolve um resumo do que foi criado. */
    public static function executar(): array
    {
        $r = [];
        $r['followups_anotacao'] = self::followupsDeAnotacoes();
        $r['orcamento'] = self::varrerOportunidades("o.orcamento_enviado_em >= ?", [gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
        $r['fechadas'] = self::varrerOportunidades("o.fechado_em >= ?", [gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
        $r['proposta_vencendo'] = self::propostasVencendo();
        $r['prazo_imovel'] = self::prazoImovel();
        $r['parada'] = self::paradas();
        [$r['sem_atendimento'], $r['escalonados']] = self::semAtendimento();
        $r['resumo_diario'] = self::resumoDiario() ? 1 : 0;
        // A limpeza das notificações lidas há 90 dias passou para Manutencao::executar (Etapa 8), também no cron.
        return $r;
    }

    /** Aplica as regras por oportunidade (orçamento, fechamento, recompra) em um lote. */
    private static function varrerOportunidades(string $cond, array $p): int
    {
        $n = 0;
        foreach (Db::todas("SELECT o.id FROM oportunidades o WHERE o.excluido_em IS NULL AND $cond LIMIT 2000", $p) as $l) {
            $n += self::aoAtualizarOportunidade((int) $l['id']);
        }
        return $n;
    }

    /**
     * Regras que dependem do estado da oportunidade. Chamada logo depois de mover etapa,
     * salvar proposta ou criar oportunidade, e também pelo cron (rede de segurança).
     * Devolve quantas tarefas criou.
     */
    public static function aoAtualizarOportunidade(int $id): int
    {
        $o = Db::linha(
            "SELECT o.id, o.vendedor_id, o.orcamento_enviado_em, o.data_venda, o.fechado_em, o.excluido_em, e.tipo AS etapa_tipo, c.nome
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN contatos c ON c.id = o.contato_id WHERE o.id = ?",
            [$id]
        );
        if (!$o || $o['excluido_em'] !== null) {
            return 0;
        }
        $cfg = self::config();
        $criadas = 0;
        $tipo = $o['etapa_tipo'];
        // Etapa 9: venda cria o pedido; venda desfeita/cancelada marca o pedido como cancelado (antes da recompra,
        // que passa a contar da montagem quando existe pedido)
        PosVenda::aoAtualizarOportunidade($id);

        if (in_array($tipo, self::TIPOS_FECHADOS, true)) {
            // Saiu do funil: cancela os follow-ups e lembretes pendentes (automáticos, da anotação e
            // as tarefas manuais do tipo follow-up). Visita, medição etc. continuam.
            TarefaRepository::cancelarAutomaticas($id, ['orcamento', 'proposta_vencendo', 'prazo_imovel', 'anotacao']);
            TarefaRepository::cancelarFollowupsManuais($id);
        }
        // Proposta que deixou de estar "enviada" (substituída, aceita, recusada): o lembrete dela perde o sentido
        Db::q(
            "UPDATE tarefas t JOIN propostas p ON t.chave_automacao LIKE CONCAT('prop:', p.id, ':%')
             SET t.cancelada_em = ?
             WHERE t.oportunidade_id = ? AND p.oportunidade_id = ? AND t.automacao = 'proposta_vencendo'
               AND p.status <> 'enviada' AND t.concluida_em IS NULL AND t.cancelada_em IS NULL",
            [agora_utc(), $id, $id]
        );
        if ($tipo !== 'ganho') {
            TarefaRepository::cancelarAutomaticas($id, ['recompra']); // venda desfeita ou cancelada
        }

        // Orçamento enviado → follow-ups em +1, +3, +7, +15 dias (uma série por envio)
        if ($tipo === 'aberta' && $o['orcamento_enviado_em'] !== null && $cfg['orcamento']['ativo']) {
            $envio = (string) $o['orcamento_enviado_em'];
            $prefixo = 'orc:' . $id . ':' . str_replace([' ', ':', '-'], '', $envio) . ':';
            TarefaRepository::cancelarAutomaticas($id, ['orcamento'], $prefixo); // série de um envio anterior
            // Vence às 9h (horário da loja) do dia do envio + N, não no minuto exato do envio
            $diaEnvio = (new DateTimeImmutable($envio, new DateTimeZone('UTC')))->setTimezone(fuso_exibicao());
            foreach (self::listaDias($cfg['orcamento']['dias']) as $d) {
                $criadas += (int) TarefaRepository::criarAutomatica([
                    'oportunidade_id' => $id, 'usuario_id' => self::responsavel($o),
                    'titulo' => "Follow-up do orçamento (+$d " . ($d === 1 ? 'dia' : 'dias') . ')',
                    'tipo' => 'follow_up', 'vence_em' => self::localParaUtc($diaEnvio->modify("+$d days")->format('Y-m-d'), '09:00'),
                    'automacao' => 'orcamento', 'chave_automacao' => $prefixo . $d,
                ]);
            }
        }

        // Venda fechada → oferecer outro ambiente em +180 dias (recompra).
        // Etapa 9: com pedido, a recompra conta da data de montagem (e só existe depois de Montado); sem pedido
        // (vendas anteriores à Etapa 9), continua contando da data da venda, como na Etapa 3.
        if ($tipo === 'ganho' && $o['data_venda'] !== null && $cfg['recompra']['ativo']) {
            $dias = max(1, (int) $cfg['recompra']['dias']);
            $pedido = PedidoRepository::daOportunidadeSistema($id);
            $base = null;
            $chave = null;
            if ($pedido === null) {
                $base = (string) $o['data_venda'];
                $chave = 'recompra:' . $id . ':' . $o['data_venda'];
            } elseif (in_array($pedido['status'], ['montado', 'concluido'], true) && $pedido['data_montagem'] !== null) {
                $base = (string) $pedido['data_montagem'];
                $chave = 'recompra:' . $id . ':m' . $pedido['data_montagem'];
            }
            // A recompra pendente de outra base (data da venda, ou montagem com data corrigida) perde o sentido
            TarefaRepository::cancelarAutomaticas($id, ['recompra'], $chave ?? 'recompra:-');
            if ($base !== null) {
                $vence = self::localParaUtc((new DateTimeImmutable($base))->modify("+$dias days")->format('Y-m-d'), '09:00');
                // Venda desfeita e refeita, ou pedido que voltou de Montado: reabre a recompra que o sistema cancelou
                $criadas += TarefaRepository::reativarAutomatica($chave, self::responsavel($o), $vence);
                $criadas += (int) TarefaRepository::criarAutomatica([
                    'oportunidade_id' => $id, 'usuario_id' => self::responsavel($o),
                    'titulo' => 'Oferecer outro ambiente (recompra)', 'tipo' => 'ligacao', 'vence_em' => $vence,
                    'automacao' => 'recompra', 'chave_automacao' => $chave,
                ]);
            }
        }
        return $criadas;
    }

    /** Anotação com "próximo follow-up" vira tarefa (rede de segurança: o controller já cria na hora). */
    public static function followupsDeAnotacoes(): int
    {
        $n = 0;
        $linhas = Db::todas(
            "SELECT a.id FROM anotacoes a JOIN oportunidades o ON o.id = a.oportunidade_id
             LEFT JOIN tarefas t ON t.chave_automacao = CONCAT('anot:', a.id)
             WHERE a.proximo_followup_em IS NOT NULL AND t.id IS NULL AND o.excluido_em IS NULL
               AND a.criado_em >= ? LIMIT 1000",
            [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]
        );
        foreach ($linhas as $l) {
            $n += (int) self::tarefaDoFollowup((int) $l['id']);
        }
        return $n;
    }

    /** Cria a tarefa de follow-up de uma anotação. */
    public static function tarefaDoFollowup(int $anotacaoId, ?int $usuarioId = null): bool
    {
        $a = Db::linha(
            'SELECT a.id, a.oportunidade_id, a.usuario_id, a.proximo_followup_em, o.vendedor_id FROM anotacoes a
             JOIN oportunidades o ON o.id = a.oportunidade_id WHERE a.id = ?',
            [$anotacaoId]
        );
        if (!$a || $a['proximo_followup_em'] === null) {
            return false;
        }
        return TarefaRepository::criarAutomatica([
            'oportunidade_id' => (int) $a['oportunidade_id'],
            'usuario_id' => $usuarioId ?? ($a['vendedor_id'] !== null ? (int) $a['vendedor_id'] : ($a['usuario_id'] !== null ? (int) $a['usuario_id'] : null)),
            'titulo' => 'Follow-up', 'tipo' => 'follow_up', 'vence_em' => $a['proximo_followup_em'],
            'origem' => 'manual', 'automacao' => 'anotacao', 'chave_automacao' => 'anot:' . $anotacaoId, 'anotacao_id' => $anotacaoId,
        ]);
    }

    /** Proposta enviada vencendo em X dias → "Renovar ou fechar proposta". */
    public static function propostasVencendo(): int
    {
        // Limpeza: lembrete de proposta que deixou de estar "enviada" (substituída, aceita, recusada)
        Db::q(
            "UPDATE tarefas t JOIN propostas p ON t.chave_automacao LIKE CONCAT('prop:', p.id, ':%') AND p.oportunidade_id = t.oportunidade_id
             SET t.cancelada_em = ?
             WHERE t.automacao = 'proposta_vencendo' AND p.status <> 'enviada' AND t.concluida_em IS NULL AND t.cancelada_em IS NULL",
            [agora_utc()]
        );
        $cfg = self::config()['proposta_vencendo'];
        if (!$cfg['ativo']) {
            return 0;
        }
        $hoje = Periodo::hojeLocal();
        $limite = (new DateTimeImmutable($hoje))->modify('+' . max(0, (int) $cfg['dias']) . ' days')->format('Y-m-d');
        $n = 0;
        $linhas = Db::todas(
            "SELECT p.id, p.versao, p.valida_ate, o.id AS oportunidade_id, o.vendedor_id
             FROM propostas p JOIN oportunidades o ON o.id = p.oportunidade_id JOIN etapas e ON e.id = o.etapa_id
             WHERE p.status = 'enviada' AND p.valida_ate BETWEEN ? AND ? AND e.tipo = 'aberta' AND o.excluido_em IS NULL LIMIT 2000",
            [$hoje, $limite]
        );
        foreach ($linhas as $l) {
            $n += (int) TarefaRepository::criarAutomatica([
                'oportunidade_id' => (int) $l['oportunidade_id'], 'usuario_id' => self::responsavel($l),
                'titulo' => 'Renovar ou fechar proposta v' . (int) $l['versao'] . ' (vence ' . date('d/m', strtotime($l['valida_ate'])) . ')',
                'tipo' => 'follow_up', 'vence_em' => agora_utc(),
                'automacao' => 'proposta_vencendo', 'chave_automacao' => 'prop:' . $l['id'] . ':' . $l['valida_ate'],
            ]);
        }
        return $n;
    }

    /** Prazo previsto do imóvel a X dias → "Retomar contato". */
    public static function prazoImovel(): int
    {
        $cfg = self::config()['prazo_imovel'];
        if (!$cfg['ativo']) {
            return 0;
        }
        $hoje = Periodo::hojeLocal();
        $limite = (new DateTimeImmutable($hoje))->modify('+' . max(0, (int) $cfg['dias']) . ' days')->format('Y-m-d');
        $n = 0;
        $linhas = Db::todas(
            "SELECT o.id, o.vendedor_id, o.prazo_previsto FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE o.prazo_previsto BETWEEN ? AND ? AND e.tipo = 'aberta' AND o.excluido_em IS NULL LIMIT 2000",
            [$hoje, $limite]
        );
        foreach ($linhas as $l) {
            $n += (int) TarefaRepository::criarAutomatica([
                'oportunidade_id' => (int) $l['id'], 'usuario_id' => self::responsavel($l),
                'titulo' => 'Retomar contato (prazo do imóvel em ' . date('d/m/Y', strtotime($l['prazo_previsto'])) . ')',
                'tipo' => 'ligacao', 'vence_em' => agora_utc(),
                'automacao' => 'prazo_imovel', 'chave_automacao' => 'prazo:' . $l['id'] . ':' . $l['prazo_previsto'],
            ]);
        }
        return $n;
    }

    /** Oportunidades abertas paradas na mesma etapa há X dias (prazo por etapa ou padrão). */
    public static function listarParadas(?array $escopo = null): array
    {
        $cfg = self::config()['parada'];
        if (!$cfg['ativo']) {
            return [];
        }
        [$esc, $p] = $escopo ?? ['1=1', []];
        return Db::todas(
            "SELECT o.id, o.vendedor_id, o.etapa_alterada_em, c.nome, e.nome AS etapa, COALESCE(e.dias_parada, ?) AS dias
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN contatos c ON c.id = o.contato_id
             WHERE e.tipo = 'aberta' AND o.excluido_em IS NULL AND o.etapa_alterada_em IS NOT NULL
               AND o.etapa_alterada_em <= DATE_SUB(?, INTERVAL COALESCE(e.dias_parada, ?) DAY) AND $esc
             ORDER BY o.etapa_alterada_em LIMIT 500",
            array_merge([(int) $cfg['dias'], agora_utc(), (int) $cfg['dias']], $p)
        );
    }

    private static function paradas(): int
    {
        $n = 0;
        foreach (self::listarParadas() as $o) {
            $dias = (int) floor((time() - strtotime($o['etapa_alterada_em'] . ' UTC')) / 86400);
            foreach (self::destinatarios($o['vendedor_id'] !== null ? (int) $o['vendedor_id'] : null) as $u) {
                $n += (int) NotificacaoRepository::criar(
                    $u, 'parada', $o['nome'] . " está parado(a) em \"{$o['etapa']}\" há $dias dias.",
                    '/oportunidades/' . $o['id'], 'parada:' . $o['id'] . ':' . $o['etapa_alterada_em'] . ':' . $u, (int) $o['id']
                );
            }
        }
        return $n;
    }

    /**
     * Leads sem atendimento (contando só o horário comercial):
     * - com conversa no WhatsApp: a mensagem do cliente mais antiga ainda sem resposta (conversas.aguardando_desde).
     *   Cada mensagem sem resposta gera a sua chave de alerta; responder (CRM ou celular) encerra o alerta.
     * - sem conversa: regra da Etapa 3 (sem primeira resposta desde a primeira mensagem ou a criação; anotação ou
     *   mudança de etapa contam como resposta).
     * Fora do alerta: etapa que não é "aberta" (não qualificado com motivo Spam/engano ou Duplicado, ganho, perdido,
     * cancelado), conversa marcada "não é lead" e contato excluído. Contato duplicado mesclado já tem as oportunidades
     * movidas para o principal (ContatoService::mesclar), então o alerta fica só uma vez, no principal.
     * Cada item: id, nome, vendedor_id, inicio, alerta_em, escalar_em.
     */
    public static function listarSemAtendimento(?array $escopo = null, ?string $agora = null): array
    {
        $cfg = self::config()['atendimento'];
        if (!$cfg['ativo']) {
            return [];
        }
        $agora ??= agora_utc();
        [$esc, $p] = $escopo ?? ['1=1', []];
        $desde = gmdate('Y-m-d H:i:s', strtotime($agora . ' UTC') - self::JANELA_ATENDIMENTO_DIAS * 86400);
        $linhas = Db::todas(
            "SELECT * FROM (
                SELECT o.id, o.vendedor_id, c.nome,
                       CASE WHEN cv.id IS NULL THEN COALESCE(o.primeira_mensagem_em, o.criado_em) ELSE cv.aguardando_desde END AS inicio
                FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN contatos c ON c.id = o.contato_id
                LEFT JOIN conversas cv ON cv.id = (SELECT MAX(x.id) FROM conversas x WHERE x.oportunidade_id = o.id)
                WHERE e.tipo = 'aberta' AND o.excluido_em IS NULL AND c.excluido_em IS NULL AND $esc
                  AND (cv.id IS NULL OR cv.nao_lead_em IS NULL)
                  AND ((cv.id IS NULL AND o.primeira_resposta_em IS NULL)
                       OR (cv.id IS NOT NULL AND cv.aguardando_desde IS NOT NULL))
             ) t WHERE t.inicio >= ? ORDER BY t.inicio LIMIT 500",
            array_merge($p, [$desde])
        );
        $min = self::minutosAlerta();
        $esc30 = max($min, (int) $cfg['escalonar_min']);
        $r = [];
        foreach ($linhas as $l) {
            $alerta = Expediente::somarMinutos($l['inicio'], $min);
            if ($alerta === null || $alerta > $agora) {
                continue;
            }
            $l['alerta_em'] = $alerta;
            $l['escalar_em'] = Expediente::somarMinutos($l['inicio'], $esc30);
            $r[] = $l;
        }
        return $r;
    }

    /**
     * Notifica os leads sem atendimento e avisa os gestores no escalonamento (uma vez por lead).
     * Os escalonamentos de uma execução vão em um único e-mail por gestor.
     */
    private static function semAtendimento(): array
    {
        $agora = agora_utc();
        $notificados = 0;
        $escalonados = 0;
        $limiteEsc = gmdate('Y-m-d H:i:s', strtotime($agora . ' UTC') - 86400);
        $minEsc = (int) self::config()['atendimento']['escalonar_min'];
        $gestores = self::gestores();
        $porGestor = []; // id do gestor => linhas do e-mail
        foreach (self::listarSemAtendimento(null, $agora) as $l) {
            $base = $l['id'] . ':' . str_replace([' ', ':', '-'], '', $l['inicio']);
            foreach (self::destinatarios($l['vendedor_id'] !== null ? (int) $l['vendedor_id'] : null) as $u) {
                $notificados += (int) NotificacaoRepository::criar(
                    $u, 'sem_atendimento', 'Lead sem atendimento: ' . $l['nome'], '/oportunidades/' . $l['id'], 'atend:' . $base . ':' . $u, (int) $l['id']
                );
            }
            // Escalona só o que venceu nas últimas 24 h: ligar o cron pela primeira vez não dispara e-mail de leads antigos
            if ($l['escalar_em'] === null || $l['escalar_em'] > $agora || $l['escalar_em'] < $limiteEsc) {
                continue;
            }
            foreach ($gestores as $g) {
                // A notificação de escalonamento é a trava: o lead só entra no e-mail quando ela é criada agora
                $nova = NotificacaoRepository::criar(
                    (int) $g['id'], 'escalonamento', 'Lead sem resposta há mais de ' . $minEsc . ' min: ' . $l['nome'],
                    '/oportunidades/' . $l['id'], 'atend_esc:' . $base . ':' . $g['id'], (int) $l['id']
                );
                if ($nova) {
                    $escalonados++;
                    $porGestor[(int) $g['id']][] = '- ' . $l['nome'] . ' (chegou em ' . data_br($l['inicio']) . "): " . url('/oportunidades/' . $l['id']);
                }
            }
        }
        foreach ($gestores as $g) {
            $linhas = $porGestor[(int) $g['id']] ?? [];
            if (!$linhas) {
                continue;
            }
            $assunto = count($linhas) === 1
                ? 'CRM: lead sem atendimento'
                : 'CRM: ' . count($linhas) . ' leads sem atendimento';
            Mailer::enviar(
                (string) $g['email'],
                $assunto,
                'Sem resposta há mais de ' . $minEsc . " minutos de expediente:\n\n" . implode("\n", $linhas) . "\n"
            );
        }
        return [$notificados, $escalonados];
    }

    /** Resumo diário para os gestores, uma vez por dia a partir do horário configurado (padrão 7h30). */
    public static function resumoDiario(bool $forcar = false): bool
    {
        $cfg = self::config()['resumo_diario'];
        if (!$cfg['ativo'] && !$forcar) {
            return false;
        }
        // Agendador: horário em America/Sao_Paulo, qualquer que seja o fuso do servidor
        $hoje = Agendador::hoje();
        $agoraLocal = Agendador::agora()->format('H:i');
        // Sai uma vez por dia, entre o horário configurado e 2 h depois (o cron parado de manhã não manda o resumo à noite)
        $limite = (new DateTimeImmutable($hoje . ' ' . $cfg['hora'], Agendador::fuso()))->modify('+2 hours')->format('H:i');
        if ($limite < (string) $cfg['hora']) {
            $limite = '23:59';
        }
        if (!$forcar && ($agoraLocal < (string) $cfg['hora'] || $agoraLocal > $limite || ConfiguracaoRepository::get('resumo_diario_enviado') === $hoje)) {
            return false;
        }

        $agora = agora_utc();
        [$iniHoje, $fimHoje] = TarefaRepository::hojeUtc();
        $pend = 't.concluida_em IS NULL AND t.cancelada_em IS NULL AND (o.id IS NULL OR o.excluido_em IS NULL)';
        $sel = "SELECT t.titulo, t.vence_em, c.nome FROM tarefas t LEFT JOIN oportunidades o ON o.id = t.oportunidade_id LEFT JOIN contatos c ON c.id = o.contato_id";
        $doDia = Db::todas("$sel WHERE $pend AND t.vence_em >= ? AND t.vence_em < ? ORDER BY t.vence_em LIMIT 100", [$iniHoje, $fimHoje]);
        $atrasadas = Db::todas("$sel WHERE $pend AND t.vence_em < ? ORDER BY t.vence_em LIMIT 100", [$iniHoje]);
        $semAtend = self::listarSemAtendimento(null, $agora);
        $semRetorno = self::propostasSemRetorno();

        $linha = static fn(array $t) => '- ' . data_br($t['vence_em'], 'd/m H:i') . ' ' . $t['titulo'] . ($t['nome'] ? ' (' . $t['nome'] . ')' : '');
        $txt = 'Resumo do dia ' . date('d/m/Y', strtotime($hoje)) . "\n\n";
        $txt .= 'Tarefas de hoje: ' . count($doDia) . "\n" . implode("\n", array_map($linha, $doDia)) . "\n\n";
        $txt .= 'Tarefas atrasadas: ' . count($atrasadas) . "\n" . implode("\n", array_map($linha, $atrasadas)) . "\n\n";
        $txt .= 'Leads sem atendimento: ' . count($semAtend) . "\n" . implode("\n", array_map(static fn($l) => '- ' . $l['nome'] . ' (desde ' . data_br($l['inicio'], 'd/m H:i') . ')', $semAtend)) . "\n\n";
        $txt .= 'Propostas sem retorno: ' . count($semRetorno) . "\n" . implode("\n", array_map(static fn($p) => '- ' . $p['nome'] . ' v' . $p['versao'] . ' ' . moeda($p['valor_final']) . ' (enviada ' . data_br($p['enviada_em'], 'd/m') . ')', $semRetorno)) . "\n\n";
        $txt .= 'Abrir o CRM: ' . url('/') . "\n";

        $ok = false;
        foreach (self::gestores() as $g) {
            $ok = Mailer::enviar((string) $g['email'], 'CRM Mobi Hauss: resumo do dia ' . date('d/m', strtotime($hoje)), $txt) || $ok;
        }
        if ($ok && !$forcar) {
            ConfiguracaoRepository::set('resumo_diario_enviado', $hoje); // se o envio falhar, o próximo cron tenta de novo
            Agendador::marcar('resumo');
        }
        return $ok;
    }

    /** Proposta enviada (a atual) de oportunidade aberta, sem contato registrado depois do envio. */
    public static function propostasSemRetorno(): array
    {
        return Db::todas(
            "SELECT p.versao, p.valor_final, p.enviada_em, c.nome FROM propostas p
             JOIN oportunidades o ON o.id = p.oportunidade_id JOIN etapas e ON e.id = o.etapa_id JOIN contatos c ON c.id = o.contato_id
             WHERE p.status = 'enviada' AND e.tipo = 'aberta' AND o.excluido_em IS NULL AND p.enviada_em IS NOT NULL
               AND (o.ultimo_contato_em IS NULL OR o.ultimo_contato_em < p.enviada_em)
             ORDER BY p.enviada_em LIMIT 100"
        );
    }

    // ------------------------------------------------------------ apoio

    private static function listaDias(mixed $dias): array
    {
        $r = [];
        foreach ((array) $dias as $d) {
            if (is_numeric($d) && (int) $d >= 1 && (int) $d <= 365) {
                $r[] = (int) $d;
            }
        }
        return array_values(array_unique($r));
    }

    private static function responsavel(array $o): ?int
    {
        return isset($o['vendedor_id']) && $o['vendedor_id'] !== null ? (int) $o['vendedor_id'] : null;
    }

    /** Gestores ativos. */
    public static function gestores(): array
    {
        return Db::todas("SELECT id, email FROM usuarios WHERE perfil = 'gestor' AND ativo = 1");
    }

    /** Quem recebe o alerta: o vendedor da oportunidade (se ativo) e os gestores, sem repetir. */
    private static function destinatarios(?int $vendedorId): array
    {
        $ids = array_map(static fn($g) => (int) $g['id'], self::gestores());
        if ($vendedorId !== null && (int) Db::valor('SELECT ativo FROM usuarios WHERE id = ?', [$vendedorId]) === 1) {
            $ids[] = $vendedorId;
        }
        return array_values(array_unique($ids));
    }

    /** Data local 'Y-m-d' + hora 'H:i' → UTC. */
    public static function localParaUtc(string $data, string $hora): string
    {
        return (new DateTimeImmutable($data . ' ' . $hora . ':00', fuso_exibicao()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

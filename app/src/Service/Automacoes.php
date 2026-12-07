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
        NotificacaoRepository::limparAntigas();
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

        if (in_array($tipo, self::TIPOS_FECHADOS, true)) {
            // Saiu do funil: cancela os follow-ups e lembretes automáticos pendentes
            TarefaRepository::cancelarAutomaticas($id, ['orcamento', 'proposta_vencendo', 'prazo_imovel']);
        }
        if ($tipo !== 'ganho') {
            TarefaRepository::cancelarAutomaticas($id, ['recompra']); // venda desfeita ou cancelada
        }

        // Orçamento enviado → follow-ups em +1, +3, +7, +15 dias (uma série por envio)
        if ($tipo === 'aberta' && $o['orcamento_enviado_em'] !== null && $cfg['orcamento']['ativo']) {
            $envio = (string) $o['orcamento_enviado_em'];
            $prefixo = 'orc:' . $id . ':' . str_replace([' ', ':', '-'], '', $envio) . ':';
            TarefaRepository::cancelarAutomaticas($id, ['orcamento'], $prefixo); // série de um envio anterior
            foreach (self::listaDias($cfg['orcamento']['dias']) as $d) {
                $criadas += (int) TarefaRepository::criarAutomatica([
                    'oportunidade_id' => $id, 'usuario_id' => self::responsavel($o),
                    'titulo' => "Follow-up do orçamento (+$d " . ($d === 1 ? 'dia' : 'dias') . ')',
                    'tipo' => 'follow_up', 'vence_em' => gmdate('Y-m-d H:i:s', strtotime($envio . ' UTC') + $d * 86400),
                    'automacao' => 'orcamento', 'chave_automacao' => $prefixo . $d,
                ]);
            }
        }

        // Venda fechada → oferecer outro ambiente em +180 dias (recompra)
        if ($tipo === 'ganho' && $o['data_venda'] !== null && $cfg['recompra']['ativo']) {
            $dias = max(1, (int) $cfg['recompra']['dias']);
            $vence = self::localParaUtc((new DateTimeImmutable($o['data_venda']))->modify("+$dias days")->format('Y-m-d'), '09:00');
            $criadas += (int) TarefaRepository::criarAutomatica([
                'oportunidade_id' => $id, 'usuario_id' => self::responsavel($o),
                'titulo' => 'Oferecer outro ambiente (recompra)', 'tipo' => 'ligacao', 'vence_em' => $vence,
                'automacao' => 'recompra', 'chave_automacao' => 'recompra:' . $id . ':' . $o['data_venda'],
            ]);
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
     * Leads sem atendimento: oportunidade aberta sem primeira resposta, contando só o horário comercial
     * desde a primeira mensagem (ou a criação). Antes da Etapa 4, uma anotação conta como resposta.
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
        $linhas = Db::todas(
            "SELECT o.id, o.vendedor_id, COALESCE(o.primeira_mensagem_em, o.criado_em) AS inicio, c.nome
             FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN contatos c ON c.id = o.contato_id
             WHERE e.tipo = 'aberta' AND o.excluido_em IS NULL AND o.primeira_resposta_em IS NULL
               AND COALESCE(o.primeira_mensagem_em, o.criado_em) >= ? AND $esc
             ORDER BY inicio LIMIT 500",
            array_merge([gmdate('Y-m-d H:i:s', strtotime($agora . ' UTC') - self::JANELA_ATENDIMENTO_DIAS * 86400)], $p)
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

    /** Notifica os leads sem atendimento e manda e-mail aos gestores no escalonamento (uma vez cada). */
    private static function semAtendimento(): array
    {
        $agora = agora_utc();
        $notificados = 0;
        $escalonados = 0;
        foreach (self::listarSemAtendimento(null, $agora) as $l) {
            $base = $l['id'] . ':' . str_replace([' ', ':', '-'], '', $l['inicio']);
            foreach (self::destinatarios($l['vendedor_id'] !== null ? (int) $l['vendedor_id'] : null) as $u) {
                $notificados += (int) NotificacaoRepository::criar(
                    $u, 'sem_atendimento', 'Lead sem atendimento: ' . $l['nome'], '/oportunidades/' . $l['id'], 'atend:' . $base . ':' . $u, (int) $l['id']
                );
            }
            // Escalona só o que venceu nas últimas 24 h: ligar o cron pela primeira vez não dispara e-mail de leads antigos
            $limiteEsc = gmdate('Y-m-d H:i:s', strtotime($agora . ' UTC') - 86400);
            if ($l['escalar_em'] !== null && $l['escalar_em'] <= $agora && $l['escalar_em'] >= $limiteEsc) {
                foreach (self::gestores() as $g) {
                    // A notificação de escalonamento é a trava: o e-mail só sai quando ela é criada agora
                    $nova = NotificacaoRepository::criar(
                        (int) $g['id'], 'escalonamento', 'Lead sem resposta há mais de ' . (int) self::config()['atendimento']['escalonar_min'] . ' min: ' . $l['nome'],
                        '/oportunidades/' . $l['id'], 'atend_esc:' . $base . ':' . $g['id'], (int) $l['id']
                    );
                    if ($nova) {
                        $escalonados++;
                        Mailer::enviar(
                            (string) $g['email'],
                            'CRM: lead sem atendimento - ' . $l['nome'],
                            "O lead {$l['nome']} está sem resposta há mais de " . (int) self::config()['atendimento']['escalonar_min'] . " minutos de expediente.\n\n"
                            . 'Chegou em: ' . data_br($l['inicio']) . "\n"
                            . 'Abrir: ' . url('/oportunidades/' . $l['id']) . "\n"
                        );
                    }
                }
            }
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
        $hoje = Periodo::hojeLocal();
        $agoraLocal = (new DateTimeImmutable('now', fuso_exibicao()))->format('H:i');
        if (!$forcar && ($agoraLocal < (string) $cfg['hora'] || ConfiguracaoRepository::get('resumo_diario_enviado') === $hoje)) {
            return false;
        }
        ConfiguracaoRepository::set('resumo_diario_enviado', $hoje);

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

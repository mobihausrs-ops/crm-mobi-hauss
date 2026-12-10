<?php
// Lote 2 (v1.2.0), item 2.3: ciclo longo de venda (planejados levam meses).
// - Motivo de perda "Adiou / ainda não é o momento" (migration 015; reconhecido pelo id gravado em motivo_adiou_id)
//   exige a data de retorno: grava oportunidades.retorno_em e cria a tarefa "Retomar contato" nesse dia, às 9h.
// - Depois dos follow-ups do orçamento (+1, +3, +7, +15 dias, Automacoes), um follow-up por mês até o prazo previsto
//   da oportunidade (sem prazo: até 6 meses). Cron idempotente: chave única por envio e por mês; só cria o mês que
//   já chegou; a tarefa mensal anterior ainda aberta é cancelada quando chega a do mês seguinte.
// - Tela "Leads mornos" (/leads/mornos): adiados + leads em follow-up mensal, no escopo do usuário.
declare(strict_types=1);

final class CicloLongo
{
    public const CHAVE_MOTIVO = 'motivo_adiou_id';
    public const CHAVE_MENSAL = 'followup_mensal_ativo';
    public const MESES_SEM_PRAZO = 6;
    private const MAX_ANOS_RETORNO = 2;

    public static function motivoAdiouId(): int
    {
        return (int) ConfiguracaoRepository::get(self::CHAVE_MOTIVO, '0');
    }

    public static function mensalAtivo(): bool
    {
        return (string) ConfiguracaoRepository::get(self::CHAVE_MENSAL, '1') !== '0';
    }

    /** Antes de mover (OportunidadesController::mover): "Adiou" exige data de retorno futura. Lança ErroValidacao. */
    public static function validarMover(int $etapaId, array $x): void
    {
        if (!self::ehAdiamento($etapaId, $x)) {
            return;
        }
        $data = (string) ($x['data_retorno'] ?? '');
        $hoje = Periodo::hojeLocal();
        $max = (new DateTimeImmutable($hoje))->modify('+' . self::MAX_ANOS_RETORNO . ' years')->format('Y-m-d');
        if (!Periodo::dataValida($data) || $data <= $hoje || $data > $max) {
            throw new ErroValidacao('Lead adiado: informe a data de retorno (depois de hoje, em até ' . self::MAX_ANOS_RETORNO . ' anos).', ['motivo_id', 'data_retorno']);
        }
    }

    /** Depois de mover com sucesso: grava a data de retorno e cria a tarefa; saindo de perdido, limpa a data. */
    public static function aposMover(int $opId, int $etapaId, array $x, int $usuarioId): void
    {
        try {
            self::registrarRetorno($opId, $etapaId, $x, $usuarioId);
        } catch (Throwable $e) {
            // A mudança de etapa já foi gravada: registra e segue (a tarefa pode ser criada à mão)
            Log::erro('Lead adiado: falha ao registrar o retorno', ['oportunidade' => $opId, 'msg' => $e->getMessage()]);
        }
    }

    private static function registrarRetorno(int $opId, int $etapaId, array $x, int $usuarioId): void
    {
        if (AtualizacaoBanco::pendente()) {
            return;
        }
        $op = Db::linha('SELECT o.id, o.vendedor_id, o.retorno_em, e.tipo FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id WHERE o.id = ?', [$opId]);
        if (!$op || (int) Db::valor('SELECT etapa_id FROM oportunidades WHERE id = ?', [$opId]) !== $etapaId) {
            return;
        }
        if (!self::ehAdiamento($etapaId, $x)) {
            if ($op['tipo'] !== 'perdido' && $op['retorno_em'] !== null) {
                OportunidadeRepository::atualizar($opId, ['retorno_em' => null]);
            }
            return;
        }
        $data = (string) $x['data_retorno'];
        OportunidadeRepository::atualizar($opId, ['retorno_em' => $data]);
        TarefaRepository::criarAutomatica([
            'oportunidade_id' => $opId, 'usuario_id' => $op['vendedor_id'] !== null ? (int) $op['vendedor_id'] : $usuarioId,
            'titulo' => 'Retomar contato (lead adiado para ' . date('d/m/Y', strtotime($data)) . ')',
            'descricao' => 'O cliente adiou a compra ("ainda não é o momento"). Retome o contato e, se ele quiser seguir, volte o lead para uma etapa aberta.',
            'tipo' => 'ligacao', 'vence_em' => Automacoes::localParaUtc($data, '09:00'),
            'automacao' => 'retorno_adiado', 'chave_automacao' => 'adiou:' . $opId . ':' . $data,
        ]);
        Auditoria::registrar('lead_adiado', 'oportunidades', $opId, ['retorno_em' => $data], $usuarioId);
    }

    /** Cron: follow-up mensal (idempotente). */
    public static function cron(): array
    {
        if (AtualizacaoBanco::pendente()) {
            return [];
        }
        // Uma vez por hora basta (o cron roda a cada 5 min; as tarefas vencem às 9h do dia)
        $ultima = (string) ConfiguracaoRepository::get('ciclo_longo_em', '');
        if ($ultima !== '' && strtotime($ultima . ' UTC') > time() - 3300) {
            return [];
        }
        ConfiguracaoRepository::set('ciclo_longo_em', agora_utc());
        // Série que perdeu o sentido: lead fechado, proposta aceita, excluído ou orçamento novo (outra série)
        $canceladas = Db::q(
            "UPDATE tarefas t JOIN oportunidades o ON o.id = t.oportunidade_id JOIN etapas e ON e.id = o.etapa_id
             SET t.cancelada_em = ?
             WHERE t.automacao = 'mensal' AND t.concluida_em IS NULL AND t.cancelada_em IS NULL
               AND (e.tipo <> 'aberta' OR e.marca_aceite = 1 OR o.excluido_em IS NOT NULL OR o.orcamento_enviado_em IS NULL
                    OR t.chave_automacao NOT LIKE CONCAT('mensal:', o.id, ':', DATE_FORMAT(o.orcamento_enviado_em, '%Y%m%d%H%i%s'), ':%'))",
            [agora_utc()]
        )->rowCount();
        if (!self::mensalAtivo()) {
            return ['mensal_canceladas' => $canceladas];
        }
        $criadas = 0;
        $hoje = Periodo::hojeLocal();
        $ultimoDia = self::ultimoFollowup();
        $linhas = Db::todas(
            "SELECT o.id, o.vendedor_id, o.orcamento_enviado_em, o.prazo_previsto FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
             WHERE e.tipo = 'aberta' AND e.marca_aceite = 0 AND o.excluido_em IS NULL AND o.orcamento_enviado_em IS NOT NULL
               AND o.orcamento_enviado_em <= ? LIMIT 3000",
            [gmdate('Y-m-d H:i:s', time() - ($ultimoDia + 27) * 86400)]
        );
        foreach ($linhas as $o) {
            $m = self::mesDevido($o, $hoje, $ultimoDia);
            if ($m === null) {
                continue;
            }
            [$k, $vence, $chave] = $m;
            if (TarefaRepository::criarAutomatica([
                'oportunidade_id' => (int) $o['id'], 'usuario_id' => $o['vendedor_id'] !== null ? (int) $o['vendedor_id'] : null,
                'titulo' => 'Follow-up mensal do orçamento (' . $k . 'º mês)',
                'descricao' => 'Lead em ciclo longo: retome o contato' . ($o['prazo_previsto'] ? ' (prazo previsto ' . date('d/m/Y', strtotime($o['prazo_previsto'])) . ')' : '') . '.',
                'tipo' => 'follow_up', 'vence_em' => Automacoes::localParaUtc($vence, '09:00'),
                'automacao' => 'mensal', 'chave_automacao' => $chave,
            ])) {
                $criadas++;
                // O mês anterior ainda aberto sai da lista (fica só o follow-up do mês atual)
                TarefaRepository::cancelarAutomaticas((int) $o['id'], ['mensal'], $chave);
            }
        }
        return ['mensal_criadas' => $criadas, 'mensal_canceladas' => $canceladas];
    }

    /**
     * Mês devido do follow-up mensal: [k, data local Y-m-d, chave] ou null. Base = dia do envio + último follow-up
     * (15 dias); mês k vence em base + k meses, enquanto não passar do prazo previsto (sem prazo: 6 meses).
     */
    public static function mesDevido(array $o, string $hoje, ?int $ultimoDia = null): ?array
    {
        $envio = (string) $o['orcamento_enviado_em'];
        $diaEnvio = (new DateTimeImmutable($envio, new DateTimeZone('UTC')))->setTimezone(fuso_exibicao())->format('Y-m-d');
        $base = (new DateTimeImmutable($diaEnvio))->modify('+' . ($ultimoDia ?? self::ultimoFollowup()) . ' days');
        $limite = $o['prazo_previsto'] ?: $base->modify('+' . self::MESES_SEM_PRAZO . ' months')->format('Y-m-d');
        $ate = min($hoje, (string) $limite);
        $k = 0;
        $vence = null;
        for ($i = 1; $i <= 60; $i++) {
            $d = $base->modify("+$i months")->format('Y-m-d');
            if ($d > $ate) {
                break;
            }
            $k = $i;
            $vence = $d;
        }
        if ($k === 0) {
            return null;
        }
        return [$k, $vence, 'mensal:' . (int) $o['id'] . ':' . str_replace([' ', ':', '-'], '', $envio) . ':' . $k];
    }

    /** Próximo follow-up mensal (data local) para a tela, ou null se a série já terminou. */
    public static function proximoMensal(array $o, string $hoje): ?string
    {
        $diaEnvio = (new DateTimeImmutable((string) $o['orcamento_enviado_em'], new DateTimeZone('UTC')))->setTimezone(fuso_exibicao())->format('Y-m-d');
        $base = (new DateTimeImmutable($diaEnvio))->modify('+' . self::ultimoFollowup() . ' days');
        $limite = $o['prazo_previsto'] ?: $base->modify('+' . self::MESES_SEM_PRAZO . ' months')->format('Y-m-d');
        for ($i = 1; $i <= 60; $i++) {
            $d = $base->modify("+$i months")->format('Y-m-d');
            if ($d > $limite) {
                return null;
            }
            if ($d >= $hoje) {
                return $d;
            }
        }
        return null;
    }

    /**
     * Leads mornos no escopo do usuário: adiados (perdido com o motivo "Adiou") e em follow-up mensal (aberta, orçamento
     * enviado há mais que o último follow-up, série ainda dentro do prazo). $tipo: '', 'adiados' ou 'mensal'.
     */
    public static function mornos(string $tipo): array
    {
        [$esc, $pe] = Acesso::escopoLeads('o');
        $sel = "SELECT o.id, o.valor_orcamento, o.orcamento_enviado_em, o.prazo_previsto, o.retorno_em, o.motivo_obs, o.vendedor_id,
                       c.nome AS cliente, e.nome AS etapa, f.nome AS funil, u.nome AS vendedor
                FROM oportunidades o JOIN contatos c ON c.id = o.contato_id JOIN etapas e ON e.id = o.etapa_id
                JOIN funis f ON f.id = o.funil_id LEFT JOIN usuarios u ON u.id = o.vendedor_id
                WHERE o.excluido_em IS NULL AND $esc";
        $r = [];
        if ($tipo !== 'mensal' && ($m = self::motivoAdiouId()) > 0) {
            foreach (Db::todas("$sel AND e.tipo = 'perdido' AND o.motivo_perda_id = ? ORDER BY o.retorno_em IS NULL, o.retorno_em LIMIT 300", array_merge($pe, [$m])) as $l) {
                $r[] = $l + ['grupo' => 'adiado', 'proximo' => $l['retorno_em']];
            }
        }
        if ($tipo !== 'adiados') {
            $hoje = Periodo::hojeLocal();
            $corte = gmdate('Y-m-d H:i:s', time() - self::ultimoFollowup() * 86400);
            foreach (Db::todas("$sel AND e.tipo = 'aberta' AND e.marca_aceite = 0 AND o.orcamento_enviado_em IS NOT NULL AND o.orcamento_enviado_em <= ? ORDER BY o.orcamento_enviado_em LIMIT 300", array_merge($pe, [$corte])) as $l) {
                $prox = self::proximoMensal($l, $hoje);
                if ($prox !== null) {
                    $r[] = $l + ['grupo' => 'mensal', 'proximo' => $prox];
                }
            }
        }
        usort($r, static fn($a, $b) => strcmp((string) ($a['proximo'] ?? '9999'), (string) ($b['proximo'] ?? '9999')));
        return $r;
    }

    /** Dia do último follow-up do orçamento (15 no padrão), lido das automações. */
    public static function ultimoFollowup(): int
    {
        $dias = array_filter(array_map('intval', (array) (Automacoes::config()['orcamento']['dias'] ?? [15])), static fn($d) => $d >= 1 && $d <= 365);
        return $dias ? max($dias) : 15;
    }

    private static function ehAdiamento(int $etapaId, array $x): bool
    {
        $adiou = self::motivoAdiouId();
        if ($adiou <= 0 || (int) ($x['motivo_id'] ?? 0) !== $adiou) {
            return false;
        }
        return Db::valor('SELECT tipo FROM etapas WHERE id = ?', [$etapaId]) === 'perdido';
    }
}

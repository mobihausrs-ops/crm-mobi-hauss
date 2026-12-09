<?php
// Tarefas: lista por abas, contadores e gravação. Consultas da tela passam por Acesso::escopoTarefas.
declare(strict_types=1);

final class TarefaRepository
{
    public const TIPOS = [
        'follow_up' => 'Follow-up', 'ligacao' => 'Ligação', 'visita' => 'Visita',
        'medicao' => 'Medição', 'envio_projeto' => 'Envio de projeto', 'outro' => 'Outro',
        // Etapa 9 (tarefas.tipo é VARCHAR(40): sem migration)
        'confirmacao' => 'Confirmar compromisso', 'pos_venda' => 'Pós-venda',
    ];
    public const ABAS = ['atrasadas' => 'Atrasadas', 'hoje' => 'Hoje', 'semana' => 'Próximos 7 dias', 'concluidas' => 'Concluídas'];

    private const SELECT = "SELECT t.id, t.oportunidade_id, t.usuario_id, t.titulo, t.descricao, t.tipo, t.vence_em, t.concluida_em, t.cancelada_em,
                t.origem, t.automacao, t.criado_em, c.nome AS contato_nome, c.whatsapp, u.nome AS responsavel,
                o.vendedor_id AS lead_vendedor_id, e.nome AS lead_etapa,
                (SELECT cv.id FROM conversas cv WHERE cv.oportunidade_id = t.oportunidade_id ORDER BY cv.ultima_msg_em DESC, cv.id DESC LIMIT 1) AS conversa_id
         FROM tarefas t
         LEFT JOIN oportunidades o ON o.id = t.oportunidade_id
         LEFT JOIN contatos c ON c.id = o.contato_id
         LEFT JOIN etapas e ON e.id = o.etapa_id
         LEFT JOIN usuarios u ON u.id = t.usuario_id";

    /** Limites (UTC) do dia local de hoje: [inicio, fim]. */
    public static function hojeUtc(): array
    {
        [$ini, $fim] = Periodo::intervaloUtc(Periodo::hojeLocal(), Periodo::hojeLocal());
        return [$ini, $fim];
    }

    /** Condição SQL de cada aba (t = tarefas). */
    private static function condicaoAba(string $aba): array
    {
        $agora = agora_utc();
        [, $fimHoje] = self::hojeUtc();
        $pendente = 't.concluida_em IS NULL AND t.cancelada_em IS NULL';
        return match ($aba) {
            'atrasadas' => ["$pendente AND t.vence_em < ?", [$agora], 't.vence_em ASC'],
            'hoje' => ["$pendente AND t.vence_em >= ? AND t.vence_em < ?", [$agora, $fimHoje], 't.vence_em ASC'],
            'semana' => ["$pendente AND t.vence_em >= ? AND t.vence_em < ?", [$fimHoje, gmdate('Y-m-d H:i:s', strtotime($fimHoje . ' UTC') + 7 * 86400)], 't.vence_em ASC'],
            default => ['t.concluida_em IS NOT NULL', [], 't.concluida_em DESC'],
        };
    }

    /**
     * Escopo da tela: nunca de oportunidade excluída.
     * Etapa 8 (segurança): o vendedor só enxerga tarefa de lead que é dele hoje. Etapa 9 (troca de vendedor):
     * a regra está toda em Acesso::escopoTarefas: tarefa de lead segue o lead (o novo responsável vê também as
     * concluídas pelo anterior; o anterior deixa de ver as outras) e o usuário sempre vê as tarefas atribuídas a ele
     * (item 16: em lead de outro vendedor, só nome e etapa, ver restringir); tarefa sem lead, só a do próprio usuário.
     */
    private static function escopo(): array
    {
        [$esc, $p] = Acesso::escopoTarefas('t');
        return ["($esc) AND (t.oportunidade_id IS NULL OR o.excluido_em IS NULL)", $p];
    }

    /**
     * Item 16 da Etapa 9: tarefa atribuída ao vendedor em lead de outro vendedor aparece só com nome e etapa do lead.
     * Telefone, conversa e o vínculo para abrir a ficha saem da linha (lead_restrito = true). O gestor vê tudo.
     */
    public static function restringir(?array $t): ?array
    {
        if ($t === null) {
            return null;
        }
        $restrito = !Acesso::ehGestor() && $t['oportunidade_id'] !== null
            && ($t['lead_vendedor_id'] === null || (int) $t['lead_vendedor_id'] !== (int) Auth::id());
        $t['lead_restrito'] = $restrito;
        if ($restrito) {
            $t['whatsapp'] = null;
            $t['conversa_id'] = null;
        } else {
            $t['lead_etapa'] = null;
        }
        unset($t['lead_vendedor_id']);
        return $t;
    }

    public static function listar(string $aba, string $tipo, int $pagina, int $porPagina = 50): array
    {
        [$cond, $pc, $ordem] = self::condicaoAba($aba);
        [$esc, $pe] = self::escopo();
        $w = "$cond AND $esc";
        $p = array_merge($pc, $pe);
        if ($tipo !== '' && isset(self::TIPOS[$tipo])) {
            $w .= ' AND t.tipo = ?';
            $p[] = $tipo;
        }
        $total = (int) Db::valor("SELECT COUNT(*) FROM tarefas t LEFT JOIN oportunidades o ON o.id = t.oportunidade_id WHERE $w", $p);
        $linhas = Db::todas(self::SELECT . " WHERE $w ORDER BY $ordem, t.id LIMIT $porPagina OFFSET " . max(0, ($pagina - 1) * $porPagina), $p);
        return [array_map([self::class, 'restringir'], $linhas), $total];
    }

    /** Quantidade por aba (pendentes) para os contadores. */
    public static function contadores(): array
    {
        [$esc, $pe] = self::escopo();
        $r = [];
        foreach (['atrasadas', 'hoje', 'semana'] as $aba) {
            [$cond, $pc] = self::condicaoAba($aba);
            $r[$aba] = (int) Db::valor("SELECT COUNT(*) FROM tarefas t LEFT JOIN oportunidades o ON o.id = t.oportunidade_id WHERE $cond AND $esc", array_merge($pc, $pe));
        }
        return $r;
    }

    public static function buscar(int $id): ?array
    {
        [$esc, $p] = self::escopo();
        return self::restringir(Db::linha(self::SELECT . " WHERE t.id = ? AND $esc", array_merge([$id], $p)));
    }

    /** Tarefas de uma oportunidade (aba Tarefas da ficha): pendentes primeiro. */
    public static function daOportunidade(int $oportunidadeId): array
    {
        [$esc, $p] = self::escopo();
        return array_map([self::class, 'restringir'], Db::todas(
            self::SELECT . " WHERE t.oportunidade_id = ? AND t.cancelada_em IS NULL AND $esc
             ORDER BY t.concluida_em IS NOT NULL, t.vence_em, t.id LIMIT 100",
            array_merge([$oportunidadeId], $p)
        ));
    }

    public static function criar(array $d): int
    {
        $campos = ['oportunidade_id', 'usuario_id', 'titulo', 'descricao', 'tipo', 'vence_em', 'origem', 'automacao', 'chave_automacao', 'anotacao_id', 'criado_por'];
        $d = array_intersect_key($d, array_flip($campos));
        $cols = implode(', ', array_keys($d));
        $marc = implode(', ', array_fill(0, count($d), '?'));
        Db::q("INSERT INTO tarefas ($cols, criado_em, atualizado_em) VALUES ($marc, ?, ?)", array_merge(array_values($d), [agora_utc(), agora_utc()]));
        return Db::ultimoId();
    }

    /** Cria só se a chave de automação ainda não existe. Devolve true se criou. */
    public static function criarAutomatica(array $d): bool
    {
        $d += ['origem' => 'automatica'];
        $campos = ['oportunidade_id', 'usuario_id', 'titulo', 'descricao', 'tipo', 'vence_em', 'origem', 'automacao', 'chave_automacao', 'anotacao_id'];
        $d = array_intersect_key($d, array_flip($campos));
        $cols = implode(', ', array_keys($d));
        $marc = implode(', ', array_fill(0, count($d), '?'));
        $st = Db::q("INSERT INTO tarefas ($cols, criado_em, atualizado_em) VALUES ($marc, ?, ?) ON DUPLICATE KEY UPDATE id = id", array_merge(array_values($d), [agora_utc(), agora_utc()]));
        return $st->rowCount() === 1;
    }

    /**
     * Volta a abrir uma automática cancelada pelo sistema (ex.: pedido voltou de Montado e foi montado de novo).
     * Só mexe na tarefa daquela chave que está cancelada e não foi concluída. Devolve 1 se reabriu.
     */
    public static function reativarAutomatica(string $chave, ?int $usuarioId, string $venceEm): int
    {
        return Db::q(
            'UPDATE tarefas SET cancelada_em = NULL, usuario_id = ?, vence_em = ?, atualizado_em = ?
             WHERE chave_automacao = ? AND cancelada_em IS NOT NULL AND concluida_em IS NULL',
            [$usuarioId, $venceEm, agora_utc(), $chave]
        )->rowCount();
    }

    public static function atualizar(int $id, array $d): void
    {
        $permitidos = ['titulo', 'descricao', 'tipo', 'vence_em', 'concluida_em', 'cancelada_em', 'usuario_id'];
        $d = array_intersect_key($d, array_flip($permitidos));
        if (!$d) {
            return;
        }
        $set = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($d)));
        Db::q("UPDATE tarefas SET $set WHERE id = ?", array_merge(array_values($d), [$id]));
    }

    /** Cancela as automáticas pendentes de uma oportunidade (ex.: venda fechada ou perdida). */
    public static function cancelarAutomaticas(int $oportunidadeId, array $automacoes, ?string $exceto = null): int
    {
        if (!$automacoes) {
            return 0;
        }
        $marc = implode(',', array_fill(0, count($automacoes), '?'));
        $sql = "UPDATE tarefas SET cancelada_em = ? WHERE oportunidade_id = ? AND automacao IN ($marc)
                AND concluida_em IS NULL AND cancelada_em IS NULL";
        $p = array_merge([agora_utc(), $oportunidadeId], $automacoes);
        if ($exceto !== null) {
            $sql .= ' AND chave_automacao NOT LIKE ?';
            $p[] = $exceto . '%';
        }
        return Db::q($sql, $p)->rowCount();
    }

    /** Cancela as tarefas manuais pendentes do tipo follow-up (oportunidade ganha ou perdida). */
    public static function cancelarFollowupsManuais(int $oportunidadeId): int
    {
        return Db::q(
            "UPDATE tarefas SET cancelada_em = ? WHERE oportunidade_id = ? AND automacao IS NULL AND tipo = 'follow_up'
             AND concluida_em IS NULL AND cancelada_em IS NULL",
            [agora_utc(), $oportunidadeId]
        )->rowCount();
    }
}

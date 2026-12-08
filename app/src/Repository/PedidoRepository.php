<?php
// Etapa 9: pedidos (pós-venda) e assistências técnicas. Consultas da tela passam por Acesso::escopoPedidos.
// Um pedido por oportunidade (criado quando ela vira venda; uq_pedidos_oportunidade na 011).
declare(strict_types=1);

final class PedidoRepository
{
    /** Funil de pós-venda, nesta ordem (ENUM da 001). */
    public const STATUS = [
        'contrato' => 'Contrato',
        'em_producao' => 'Em produção',
        'pronto' => 'Pronto',
        'entregue' => 'Entregue',
        'montado' => 'Montado',
        'concluido' => 'Concluído',
    ];
    /** Status que ainda não foram entregues (contam para "atrasado"). */
    public const ANTES_DA_ENTREGA = ['contrato', 'em_producao', 'pronto'];
    /** Status que ainda não estão prontos (contam para "prazo em até 7 dias sem Pronto"). */
    public const ANTES_DE_PRONTO = ['contrato', 'em_producao'];
    public const DIAS_ALERTA_PRAZO = 7;

    public const TIPOS_ASSISTENCIA = ['peca_faltando' => 'Peça faltando', 'ajuste' => 'Ajuste', 'avaria' => 'Avaria', 'outro' => 'Outro'];
    public const STATUS_ASSISTENCIA = ['aberta' => 'Aberta', 'agendada' => 'Agendada', 'resolvida' => 'Resolvida'];

    private const SELECT = "SELECT p.*, o.vendedor_id, o.data_venda, o.contato_id, c.nome AS contato_nome, c.whatsapp, u.nome AS vendedor_nome,
                (SELECT COUNT(*) FROM assistencias a WHERE a.pedido_id = p.id AND a.status <> 'resolvida') AS assistencias_abertas
         FROM pedidos p
         JOIN oportunidades o ON o.id = p.oportunidade_id
         JOIN contatos c ON c.id = o.contato_id
         LEFT JOIN usuarios u ON u.id = o.vendedor_id";

    private static function escopo(): array
    {
        [$esc, $p] = Acesso::escopoPedidos('p');
        return ["($esc) AND o.excluido_em IS NULL", $p];
    }

    public static function buscar(int $id): ?array
    {
        [$esc, $p] = self::escopo();
        return Db::linha(self::SELECT . " WHERE p.id = ? AND $esc", array_merge([$id], $p));
    }

    /** Pedido da oportunidade (com o cancelado), no escopo. */
    public static function daOportunidade(int $oportunidadeId): ?array
    {
        [$esc, $p] = self::escopo();
        return Db::linha(self::SELECT . " WHERE p.oportunidade_id = ? AND $esc", array_merge([$oportunidadeId], $p));
    }

    /** Sem escopo (automações e cron). */
    public static function daOportunidadeSistema(int $oportunidadeId): ?array
    {
        return Db::linha('SELECT * FROM pedidos WHERE oportunidade_id = ?', [$oportunidadeId]);
    }

    /** Pedidos ativos (não cancelados) para o Kanban de pós-venda. Filtro opcional por texto (nome ou número). */
    public static function ativos(string $q = ''): array
    {
        [$esc, $p] = self::escopo();
        $w = "p.cancelado_em IS NULL AND $esc";
        if ($q !== '') {
            $like = '%' . ContatoRepository::escaparLike($q) . '%';
            $w .= ' AND (c.nome LIKE ? OR p.numero LIKE ?)';
            array_push($p, $like, $like);
        }
        return Db::todas(self::SELECT . " WHERE $w ORDER BY p.prazo_entrega IS NULL, p.prazo_entrega, p.id LIMIT 1000", $p);
    }

    /**
     * Situação do prazo para a tela e os alertas: 'atrasado' (prazo passou e não foi entregue),
     * 'prazo_proximo' (prazo em até 7 dias e ainda não está Pronto) ou null.
     */
    public static function situacaoPrazo(array $p, ?string $hoje = null): ?string
    {
        $hoje ??= Periodo::hojeLocal();
        if ($p['cancelado_em'] !== null || $p['prazo_entrega'] === null) {
            return null;
        }
        if (in_array($p['status'], self::ANTES_DA_ENTREGA, true) && $p['prazo_entrega'] < $hoje) {
            return 'atrasado';
        }
        $limite = (new DateTimeImmutable($hoje))->modify('+' . self::DIAS_ALERTA_PRAZO . ' days')->format('Y-m-d');
        if (in_array($p['status'], self::ANTES_DE_PRONTO, true) && $p['prazo_entrega'] >= $hoje && $p['prazo_entrega'] <= $limite) {
            return 'prazo_proximo';
        }
        return null;
    }

    public static function atualizar(int $id, array $d): void
    {
        $permitidos = ['numero', 'data_contrato', 'prazo_entrega', 'status', 'cancelado_em', 'data_entrega', 'data_montagem', 'montado_em', 'montador',
            'nps', 'nps_em', 'avaliacao_google_pedida', 'avaliacao_pedida_em', 'avaliacao_google_recebida', 'avaliacao_recebida_em',
            'foto_ambiente_pedida', 'foto_ambiente_recebida', 'foto_recebida_em', 'observacao'];
        $d = array_intersect_key($d, array_flip($permitidos));
        if (!$d) {
            return;
        }
        $set = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($d)));
        Db::q("UPDATE pedidos SET $set, atualizado_em = ? WHERE id = ?", array_merge(array_values($d), [agora_utc(), $id]));
    }

    // ------------------------------------------------------------------ assistências

    private const SELECT_ASSIST = "SELECT a.*, p.numero, p.oportunidade_id, c.nome AS contato_nome, ua.nome AS aberta_por_nome, ur.nome AS resolvida_por_nome,
                (SELECT cp.id FROM compromissos cp WHERE cp.assistencia_id = a.id AND cp.status = 'agendado' ORDER BY cp.inicio LIMIT 1) AS compromisso_id,
                (SELECT cp.inicio FROM compromissos cp WHERE cp.assistencia_id = a.id AND cp.status = 'agendado' ORDER BY cp.inicio LIMIT 1) AS compromisso_inicio
         FROM assistencias a
         JOIN pedidos p ON p.id = a.pedido_id
         JOIN oportunidades o ON o.id = p.oportunidade_id
         JOIN contatos c ON c.id = o.contato_id
         LEFT JOIN usuarios ua ON ua.id = a.aberta_por
         LEFT JOIN usuarios ur ON ur.id = a.resolvida_por";

    public static function assistencia(int $id): ?array
    {
        [$esc, $p] = self::escopo();
        return Db::linha(self::SELECT_ASSIST . " WHERE a.id = ? AND $esc", array_merge([$id], $p));
    }

    public static function assistenciasDoPedido(int $pedidoId): array
    {
        [$esc, $p] = self::escopo();
        return Db::todas(self::SELECT_ASSIST . " WHERE a.pedido_id = ? AND $esc ORDER BY a.status = 'resolvida', a.aberta_em DESC LIMIT 100", array_merge([$pedidoId], $p));
    }

    /** Assistências ainda não resolvidas (tela de pedidos). */
    public static function assistenciasAbertas(): array
    {
        [$esc, $p] = self::escopo();
        return Db::todas(self::SELECT_ASSIST . " WHERE a.status <> 'resolvida' AND p.cancelado_em IS NULL AND $esc ORDER BY a.aberta_em LIMIT 200", $p);
    }

    public static function criarAssistencia(int $pedidoId, string $tipo, string $descricao, ?int $usuario): int
    {
        Db::q(
            'INSERT INTO assistencias (pedido_id, tipo, descricao, status, aberta_em, aberta_por, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$pedidoId, $tipo, $descricao, 'aberta', agora_utc(), $usuario, agora_utc(), agora_utc()]
        );
        return Db::ultimoId();
    }

    public static function atualizarAssistencia(int $id, array $d): void
    {
        $permitidos = ['status', 'resolvida_em', 'resolucao', 'resolvida_por'];
        $d = array_intersect_key($d, array_flip($permitidos));
        if (!$d) {
            return;
        }
        $set = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($d)));
        Db::q("UPDATE assistencias SET $set, atualizado_em = ? WHERE id = ?", array_merge(array_values($d), [agora_utc(), $id]));
    }
}

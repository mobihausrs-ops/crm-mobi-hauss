<?php
// Etapa 9: compromissos da agenda (tabela compromissos, da 001 + 011). Consultas da tela passam por Acesso::escopoCompromissos.
// Horários em UTC no banco; a tela converte com data_br() no fuso da loja.
declare(strict_types=1);

final class CompromissoRepository
{
    /** Tipos (ENUM da 001) com rótulo e classe de cor da tela (cor nunca é o único sinal: o rótulo vai junto). */
    public const TIPOS = [
        'visita' => 'Visita ao showroom',
        'medicao' => 'Medição',
        'apresentacao' => 'Apresentação de projeto',
        'entrega' => 'Entrega',
        'montagem' => 'Montagem',
        'assistencia' => 'Assistência',
    ];
    public const STATUS = [
        'agendado' => 'Agendado',
        'realizado' => 'Realizado',
        'nao_compareceu' => 'Não compareceu',
        'cancelado' => 'Cancelado',
    ];
    /** Duração usada quando o fim não é informado. */
    public const DURACAO_PADRAO_MIN = 60;

    private const SELECT = "SELECT cp.*, c.nome AS contato_nome, c.whatsapp, u.nome AS responsavel_nome, o.vendedor_id,
                (SELECT cv.id FROM conversas cv WHERE cv.oportunidade_id = cp.oportunidade_id ORDER BY cv.ultima_msg_em DESC, cv.id DESC LIMIT 1) AS conversa_id,
                EXISTS (SELECT 1 FROM compromissos x WHERE x.responsavel = cp.responsavel AND x.id <> cp.id AND x.status = 'agendado'
                        AND cp.status = 'agendado' AND x.inicio < COALESCE(cp.fim, DATE_ADD(cp.inicio, INTERVAL 60 MINUTE))
                        AND COALESCE(x.fim, DATE_ADD(x.inicio, INTERVAL 60 MINUTE)) > cp.inicio) AS em_conflito
         FROM compromissos cp
         LEFT JOIN oportunidades o ON o.id = cp.oportunidade_id
         LEFT JOIN contatos c ON c.id = o.contato_id
         LEFT JOIN usuarios u ON u.id = cp.responsavel";

    /** Escopo do perfil + nunca compromisso de oportunidade excluída. */
    private static function escopo(): array
    {
        [$esc, $p] = Acesso::escopoCompromissos('cp');
        return ["($esc) AND (cp.oportunidade_id IS NULL OR o.excluido_em IS NULL)", $p];
    }

    public static function buscar(int $id): ?array
    {
        [$esc, $p] = self::escopo();
        return Db::linha(self::SELECT . " WHERE cp.id = ? AND $esc", array_merge([$id], $p));
    }

    /**
     * Compromissos que começam no intervalo UTC [de, ate), no escopo, sem os cancelados (a não ser que peça).
     * Filtros: responsavel (id), tipo.
     */
    public static function noPeriodo(string $deUtc, string $ateUtc, array $f = []): array
    {
        [$esc, $p] = self::escopo();
        $w = ["cp.inicio >= ?", "cp.inicio < ?", $esc];
        $p = array_merge([$deUtc, $ateUtc], $p);
        if (empty($f['cancelados'])) {
            $w[] = "cp.status <> 'cancelado'";
        }
        if (!empty($f['responsavel'])) {
            $w[] = 'cp.responsavel = ?';
            $p[] = (int) $f['responsavel'];
        }
        if (!empty($f['tipo']) && isset(self::TIPOS[$f['tipo']])) {
            $w[] = 'cp.tipo = ?';
            $p[] = $f['tipo'];
        }
        return Db::todas(self::SELECT . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY cp.inicio, cp.id LIMIT 1000', $p);
    }

    /** Compromissos de uma oportunidade (ficha): próximos primeiro, depois os passados. */
    public static function daOportunidade(int $oportunidadeId): array
    {
        [$esc, $p] = self::escopo();
        return Db::todas(
            self::SELECT . " WHERE cp.oportunidade_id = ? AND $esc ORDER BY cp.inicio < ?, IF(cp.inicio < ?, NULL, cp.inicio), cp.inicio DESC LIMIT 100",
            array_merge([$oportunidadeId], $p, [agora_utc(), agora_utc()])
        );
    }

    /**
     * Compromissos agendados do mesmo responsável que se sobrepõem ao horário (sem escopo: o conflito é da pessoa).
     * Só devolve horário e tipo; o nome do cliente vai só se o usuário enxerga o compromisso.
     */
    public static function conflitos(int $responsavel, string $inicioUtc, string $fimUtc, ?int $exceto = null): array
    {
        $linhas = Db::todas(
            "SELECT cp.id, cp.tipo, cp.inicio, COALESCE(cp.fim, DATE_ADD(cp.inicio, INTERVAL 60 MINUTE)) AS fim
             FROM compromissos cp LEFT JOIN oportunidades o ON o.id = cp.oportunidade_id
             WHERE cp.responsavel = ? AND cp.status = 'agendado' AND cp.id <> ?
               AND (cp.oportunidade_id IS NULL OR o.excluido_em IS NULL)
               AND cp.inicio < ? AND COALESCE(cp.fim, DATE_ADD(cp.inicio, INTERVAL 60 MINUTE)) > ?
             ORDER BY cp.inicio LIMIT 10",
            [$responsavel, (int) $exceto, $fimUtc, $inicioUtc]
        );
        foreach ($linhas as &$l) {
            $visivel = self::buscar((int) $l['id']);
            $l['visivel'] = $visivel !== null;
            $l['contato_nome'] = $visivel['contato_nome'] ?? null;
        }
        return $linhas;
    }

    public static function criar(array $d): int
    {
        $campos = ['oportunidade_id', 'pedido_id', 'assistencia_id', 'tipo', 'inicio', 'fim', 'responsavel', 'endereco', 'status', 'observacao', 'criado_por'];
        $d = array_intersect_key($d, array_flip($campos));
        $cols = implode(', ', array_keys($d));
        $marc = implode(', ', array_fill(0, count($d), '?'));
        Db::q("INSERT INTO compromissos ($cols, criado_em, atualizado_em) VALUES ($marc, ?, ?)", array_merge(array_values($d), [agora_utc(), agora_utc()]));
        return Db::ultimoId();
    }

    public static function atualizar(int $id, array $d): void
    {
        $permitidos = ['tipo', 'inicio', 'fim', 'responsavel', 'endereco', 'status', 'status_em', 'status_por', 'status_motivo', 'observacao'];
        $d = array_intersect_key($d, array_flip($permitidos));
        if (!$d) {
            return;
        }
        $set = implode(', ', array_map(static fn($c) => "$c = ?", array_keys($d)));
        Db::q("UPDATE compromissos SET $set, atualizado_em = ? WHERE id = ?", array_merge(array_values($d), [agora_utc(), $id]));
    }

    /** Usuários ativos que podem ser responsáveis. */
    public static function responsaveis(): array
    {
        return Db::todas("SELECT id, nome, perfil FROM usuarios WHERE ativo = 1 AND perfil <> 'montador' ORDER BY nome"); // Lote 4: montador usa a equipe
    }

    /** Endereço do contato em uma linha (padrão do compromisso). */
    public static function enderecoDoContato(int $oportunidadeId): ?string
    {
        $c = Db::linha(
            'SELECT c.endereco, c.bairro, c.cidade, c.uf FROM oportunidades o JOIN contatos c ON c.id = o.contato_id WHERE o.id = ?',
            [$oportunidadeId]
        );
        if (!$c) {
            return null;
        }
        $partes = array_filter([trim((string) $c['endereco']), trim((string) $c['bairro']),
            trim(trim((string) $c['cidade']) . ((string) $c['uf'] !== '' ? '/' . $c['uf'] : ''), '/')], static fn($x) => $x !== '');
        return $partes ? mb_substr(implode(', ', $partes), 0, 255) : null;
    }
}

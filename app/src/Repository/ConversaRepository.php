<?php
// Conversas e mensagens do WhatsApp. Toda consulta da tela passa por Acesso::escopoConversas (vendedor vê só as dele).
declare(strict_types=1);

final class ConversaRepository
{
    public const FILTROS = ['todas' => 'Todas', 'sem_resposta' => 'Sem resposta', 'minhas' => 'Minhas', 'encerradas' => 'Encerradas'];
    public const POR_PAGINA = 40;

    private const SELECT = "SELECT cv.id, cv.contato_id, cv.oportunidade_id, cv.wa_id, cv.wa_user_id, cv.status, cv.ultima_msg_em, cv.ultima_msg_de,
               cv.aguardando_desde, cv.nao_lidas, cv.previa, cv.janela_expira_em, cv.janela_entrada_expira_em, cv.referral_em,
               cv.atribuida_a, cv.atualizado_em, c.nome, c.whatsapp, o.atribuicao_tipo, o.anuncio_id, o.vendedor_id
        FROM conversas cv
        JOIN contatos c ON c.id = cv.contato_id
        LEFT JOIN oportunidades o ON o.id = cv.oportunidade_id AND o.excluido_em IS NULL";

    /** Lista da caixa de entrada (filtro, busca e paginação por deslocamento). */
    public static function listar(string $filtro, string $q, int $offset = 0): array
    {
        [$w, $p] = self::condicoes($filtro, $q);
        $lim = self::POR_PAGINA + 1;
        $offset = max(0, min($offset, 100000));
        $linhas = Db::todas(self::SELECT . " WHERE $w ORDER BY cv.ultima_msg_em DESC, cv.id DESC LIMIT $lim OFFSET $offset", $p);
        $mais = count($linhas) > self::POR_PAGINA;
        return [array_map([self::class, 'item'], array_slice($linhas, 0, self::POR_PAGINA)), $mais];
    }

    /** Alguma conversa do escopo mudou desde $desde? (polling) */
    public static function mudouDesde(string $desde): bool
    {
        [$esc, $p] = Acesso::escopoConversas('cv');
        return (bool) Db::valor("SELECT 1 FROM conversas cv WHERE cv.atualizado_em >= ? AND cv.ultima_msg_em IS NOT NULL AND $esc LIMIT 1", array_merge([$desde], $p));
    }

    private static function condicoes(string $filtro, string $q): array
    {
        [$esc, $p] = Acesso::escopoConversas('cv');
        $w = ['c.excluido_em IS NULL', 'cv.ultima_msg_em IS NOT NULL', $esc];
        switch ($filtro) {
            case 'sem_resposta':
                $w[] = "cv.aguardando_desde IS NOT NULL AND cv.status <> 'encerrada'";
                break;
            case 'minhas':
                $w[] = '(cv.atribuida_a = ? OR o.vendedor_id = ?)';
                $p[] = (int) Auth::id();
                $p[] = (int) Auth::id();
                $w[] = "cv.status <> 'encerrada'";
                break;
            case 'encerradas':
                $w[] = "cv.status = 'encerrada'";
                break;
            default:
                $w[] = "cv.status <> 'encerrada'";
        }
        $q = trim($q);
        if ($q !== '') {
            $cond = 'c.nome LIKE ?';
            $p[] = '%' . ContatoRepository::escaparLike($q) . '%';
            $dig = preg_replace('/\D/', '', $q) ?? '';
            if (strlen($dig) >= 4) {
                $cond .= ' OR c.whatsapp LIKE ? OR cv.wa_id LIKE ?';
                $p[] = '%' . $dig . '%';
                $p[] = '%' . $dig . '%';
            }
            $w[] = "($cond)";
        }
        return [implode(' AND ', $w), $p];
    }

    /** Uma conversa dentro do escopo do usuário (ou null). */
    public static function buscar(int $id): ?array
    {
        [$esc, $p] = Acesso::escopoConversas('cv');
        return Db::linha(self::SELECT . " WHERE cv.id = ? AND c.excluido_em IS NULL AND $esc", array_merge([$id], $p));
    }

    /** Conversa mais recente de uma oportunidade (a ficha já conferiu o escopo da oportunidade). */
    public static function daOportunidade(int $opId): ?array
    {
        return Db::linha(self::SELECT . ' WHERE cv.oportunidade_id = ? ORDER BY cv.ultima_msg_em DESC, cv.id DESC LIMIT 1', [$opId]);
    }

    /** IDs de conversa por contato (botão "Abrir conversa" das tarefas e do contato). */
    public static function idDoContato(int $contatoId): ?int
    {
        $id = Db::valor('SELECT id FROM conversas WHERE contato_id = ? AND ultima_msg_em IS NOT NULL ORDER BY ultima_msg_em DESC LIMIT 1', [$contatoId]);
        return $id === null ? null : (int) $id;
    }

    /** Mensagens da conversa, da mais antiga para a mais nova; $antes = [enviada_em, id] da mais antiga já carregada. */
    public static function mensagens(int $conversaId, int $limite = 50, ?array $antes = null): array
    {
        $sql = "SELECT m.*, u.nome AS usuario_nome FROM mensagens m LEFT JOIN usuarios u ON u.id = m.usuario_id WHERE m.conversa_id = ?";
        $p = [$conversaId];
        if ($antes !== null) {
            $sql .= ' AND (COALESCE(m.enviada_em, m.criado_em) < ? OR (COALESCE(m.enviada_em, m.criado_em) = ? AND m.id < ?))';
            array_push($p, $antes[0], $antes[0], $antes[1]);
        }
        $limite = max(1, min(200, $limite));
        $linhas = Db::todas($sql . " ORDER BY COALESCE(m.enviada_em, m.criado_em) DESC, m.id DESC LIMIT " . ($limite + 1), $p);
        $mais = count($linhas) > $limite;
        return [array_reverse(array_slice($linhas, 0, $limite)), $mais];
    }

    public static function mensagensDesde(int $conversaId, string $desde): array
    {
        return Db::todas(
            "SELECT m.*, u.nome AS usuario_nome FROM mensagens m LEFT JOIN usuarios u ON u.id = m.usuario_id
             WHERE m.conversa_id = ? AND m.atualizado_em >= ? ORDER BY COALESCE(m.enviada_em, m.criado_em), m.id LIMIT 200",
            [$conversaId, $desde]
        );
    }

    public static function marcarLida(int $id): void
    {
        Db::q('UPDATE conversas SET nao_lidas = 0 WHERE id = ? AND nao_lidas > 0', [$id]);
    }

    /** Item da lista (textos prontos; o navegador só usa textContent). */
    public static function item(array $r): array
    {
        $nome = (string) $r['nome'];
        $partes = preg_split('/\s+/u', trim($nome)) ?: [];
        $ini = mb_strtoupper(mb_substr($partes[0] ?? '?', 0, 1) . (count($partes) > 1 ? mb_substr((string) end($partes), 0, 1) : ''));
        $hoje = data_br(agora_utc(), 'Y-m-d');
        $quando = $r['ultima_msg_em'] ? (data_br($r['ultima_msg_em'], 'Y-m-d') === $hoje ? data_br($r['ultima_msg_em'], 'H:i') : data_br($r['ultima_msg_em'], 'd/m')) : '';
        $semResposta = $r['aguardando_desde'] !== null && $r['status'] !== 'encerrada';
        return [
            'id' => (int) $r['id'],
            'nome' => $nome,
            'iniciais' => $ini !== '' ? $ini : '?',
            'previa' => (string) ($r['previa'] ?? ''),
            'de_mim' => $r['ultima_msg_de'] === 'empresa',
            'quando' => $quando,
            'quando_completo' => data_br($r['ultima_msg_em']),
            'nao_lidas' => (int) $r['nao_lidas'],
            'anuncio' => ($r['atribuicao_tipo'] ?? '') === 'ctwa',
            'sem_resposta' => $semResposta ? 'Sem resposta há ' . Tempo::decorrido($r['aguardando_desde']) : '',
            'encerrada' => $r['status'] === 'encerrada',
        ];
    }

    /** Mensagem para a tela (textos prontos; mídia só por rota autenticada). */
    public static function mensagemJson(array $m): array
    {
        $quando = $m['enviada_em'] ?? $m['criado_em'];
        $hoje = data_br(agora_utc(), 'Y-m-d');
        $ontem = data_br(gmdate('Y-m-d H:i:s', time() - 86400), 'Y-m-d');
        $dia = data_br($quando, 'Y-m-d');
        $midia = null;
        if ($m['midia_status'] !== null) {
            $cat = WhatsappMidia::MIMES[(string) $m['midia_mime']][0] ?? (in_array($m['tipo'], WhatsappProcessador::TIPOS_MIDIA, true) ? $m['tipo'] : 'document');
            $ok = $m['midia_status'] === 'baixada' && $m['midia_caminho'] !== null;
            $midia = [
                'categoria' => $cat,
                'status' => $m['midia_status'],
                'url' => $ok ? url('/conversas/midia/' . (int) $m['id']) : null,
                'baixar' => $ok ? url('/conversas/midia/' . (int) $m['id'] . '?baixar=1') : null,
                'nome' => (string) ($m['midia_nome'] ?: ''),
                'tamanho' => $m['midia_tamanho'] !== null ? self::tamanho((int) $m['midia_tamanho']) : '',
                'aviso' => ['pendente' => 'Baixando o arquivo…', 'falhou' => 'Arquivo não disponível', 'expirada' => 'Arquivo expirado (não foi baixado a tempo)', 'apagada' => 'Arquivo apagado pela retenção'][$m['midia_status']] ?? '',
            ];
        }
        $autor = $m['direcao'] === 'entrada' ? '' : ($m['origem'] === 'celular' ? 'Celular' : (string) ($m['usuario_nome'] ?? 'CRM'));
        return [
            'id' => (int) $m['id'],
            'direcao' => $m['direcao'],
            'origem' => $m['origem'],
            'tipo' => $m['tipo'],
            'texto' => $m['apagada_em'] !== null ? null : $m['texto'],
            'status' => $m['status'],
            'erro' => $m['status'] === 'falhou' || ($m['direcao'] === 'entrada' && $m['erro']) ? (string) $m['erro'] : '',
            'hora' => data_br($quando, 'H:i'),
            'quando' => data_br($quando),
            'ordem' => $quando . '#' . str_pad((string) $m['id'], 10, '0', STR_PAD_LEFT),
            'dia' => $dia,
            'dia_txt' => $dia === $hoje ? 'Hoje' : ($dia === $ontem ? 'Ontem' : data_br($quando, 'd/m/Y')),
            'autor' => $autor,
            'template' => (string) ($m['template_nome'] ?? ''),
            'midia' => $midia,
            'editada' => $m['editada_em'] !== null,
            'apagada' => $m['apagada_em'] !== null,
            'historico' => (int) $m['historico'] === 1,
            'cobrada' => $m['pricing_tipo'] === 'regular',
        ];
    }

    public static function tamanho(int $b): string
    {
        return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($b / 1024)) . ' KB';
    }
}

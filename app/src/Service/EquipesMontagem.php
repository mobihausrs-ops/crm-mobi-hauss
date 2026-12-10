<?php
// Lote 4 (4.2): equipes de montagem (própria ou terceirizada), membros e a agenda da equipe.
// Regra de horário: a mesma equipe não pode ter dois compromissos AGENDADOS que se sobrepõem (bloqueio, não aviso).
// A conferência roda numa transação que trava PRIMEIRO a linha da equipe e depois a do compromisso (SELECT ... FOR
// UPDATE), sempre nessa ordem (a ordem inversa travava em impasse com a leitura travada dos outros compromissos da
// equipe), e lê os outros compromissos da equipe com leitura travada: duas pessoas atribuindo ou editando ao mesmo
// tempo ficam em fila e a segunda recebe o conflito. Fim vazio vale 60 min (mesma regra da agenda).
declare(strict_types=1);

final class EquipesMontagem
{
    public const TIPOS = ['propria' => 'Própria', 'terceirizada' => 'Terceirizada'];
    public const CHAVE_CHECKLIST = 'montagem_checklist_itens';
    public const MAX_ITENS_CHECKLIST = 30;
    /** Tipos de compromisso que aceitam equipe. */
    public const TIPOS_COMPROMISSO = ['montagem'];

    private static ?bool $disponivel = null;

    /** Banco já tem a migration 017? (sem ela, as telas novas avisam e a agenda segue como antes) */
    public static function disponivel(): bool
    {
        return self::$disponivel ??= !AtualizacaoBanco::pendente();
    }

    public static function todas(bool $soAtivas = false): array
    {
        $equipes = Db::todas('SELECT * FROM equipes_montagem' . ($soAtivas ? ' WHERE ativo = 1' : '') . ' ORDER BY ativo DESC, nome');
        $membros = Db::todas('SELECT m.*, u.nome AS usuario_nome, u.email AS usuario_email, u.ativo AS usuario_ativo
                              FROM equipe_membros m LEFT JOIN usuarios u ON u.id = m.usuario_id ORDER BY m.nome');
        $por = [];
        foreach ($membros as $m) {
            $por[(int) $m['equipe_id']][] = $m;
        }
        foreach ($equipes as &$e) {
            $e['membros'] = $por[(int) $e['id']] ?? [];
        }
        return $equipes;
    }

    public static function buscar(int $id): ?array
    {
        return Db::linha('SELECT * FROM equipes_montagem WHERE id = ?', [$id]);
    }

    public static function salvar(?int $id, string $nome, string $tipo, ?string $telefone, ?string $obs, int $ativo): int
    {
        if ($nome === '') {
            throw new ErroValidacao('Informe o nome da equipe.');
        }
        if (!isset(self::TIPOS[$tipo])) {
            throw new ErroValidacao('Escolha se a equipe é própria ou terceirizada.');
        }
        if ($telefone !== null && !preg_match('/^[0-9 ()+\-]{8,30}$/', $telefone)) {
            throw new ErroValidacao('Telefone inválido (use só números, espaço, parênteses, + e -).');
        }
        if ($id) {
            if (!self::buscar($id)) {
                throw new ErroValidacao('Equipe não encontrada.');
            }
            Db::q('UPDATE equipes_montagem SET nome = ?, tipo = ?, telefone = ?, observacao = ?, ativo = ? WHERE id = ?', [$nome, $tipo, $telefone, $obs, $ativo, $id]);
            return $id;
        }
        Db::q('INSERT INTO equipes_montagem (nome, tipo, telefone, observacao, ativo, criado_por, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$nome, $tipo, $telefone, $obs, $ativo, Auth::id(), agora_utc(), agora_utc()]);
        return Db::ultimoId();
    }

    /** Membro pelo nome; usuarioId (opcional) precisa ser montador ativo e fica em uma equipe só. */
    public static function adicionarMembro(int $equipeId, string $nome, ?int $usuarioId): int
    {
        if (!self::buscar($equipeId)) {
            throw new ErroValidacao('Equipe não encontrada.');
        }
        if ($usuarioId !== null) {
            $u = Db::linha("SELECT id, nome FROM usuarios WHERE id = ? AND perfil = 'montador' AND ativo = 1", [$usuarioId]);
            if (!$u) {
                throw new ErroValidacao('Escolha um usuário ativo com perfil montador.');
            }
            $outra = Db::valor('SELECT e.nome FROM equipe_membros m JOIN equipes_montagem e ON e.id = m.equipe_id WHERE m.usuario_id = ?', [$usuarioId]);
            if ($outra !== null) {
                throw new ErroValidacao('Este montador já está na equipe ' . $outra . '. Tire-o de lá antes.');
            }
            if ($nome === '') {
                $nome = (string) $u['nome'];
            }
        }
        if ($nome === '') {
            throw new ErroValidacao('Informe o nome do membro.');
        }
        try {
            Db::q('INSERT INTO equipe_membros (equipe_id, nome, usuario_id, criado_em) VALUES (?, ?, ?, ?)', [$equipeId, $nome, $usuarioId, agora_utc()]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new ErroValidacao('Este montador já está em outra equipe.');
            }
            throw $e;
        }
        return Db::ultimoId();
    }

    public static function removerMembro(int $membroId): ?array
    {
        $m = Db::linha('SELECT * FROM equipe_membros WHERE id = ?', [$membroId]);
        if ($m) {
            Db::q('DELETE FROM equipe_membros WHERE id = ?', [$membroId]);
        }
        return $m;
    }

    /** Usuários montadores ativos que ainda não estão em equipe nenhuma. */
    public static function montadoresLivres(): array
    {
        return Db::todas("SELECT u.id, u.nome FROM usuarios u WHERE u.perfil = 'montador' AND u.ativo = 1
                          AND NOT EXISTS (SELECT 1 FROM equipe_membros m WHERE m.usuario_id = u.id) ORDER BY u.nome");
    }

    /** Equipe ativa do usuário montador (ou null). */
    public static function equipeDoUsuario(int $usuarioId): ?array
    {
        return Db::linha('SELECT e.* FROM equipe_membros m JOIN equipes_montagem e ON e.id = m.equipe_id WHERE m.usuario_id = ? AND e.ativo = 1', [$usuarioId]);
    }

    // ------------------------------------------------------------------ agenda da equipe

    /**
     * POST da agenda (gestor): põe ou tira a equipe do compromisso de montagem. Bloqueia se a equipe já tem outro
     * compromisso agendado no horário. Devolve a mensagem de sucesso.
     */
    public static function atribuir(int $compromissoId, ?int $equipeId): string
    {
        return Db::transacao(static function () use ($compromissoId, $equipeId): string {
            $e = null;
            if ($equipeId !== null) { // equipe antes do compromisso (ordem única das travas)
                $e = Db::linha('SELECT id, nome FROM equipes_montagem WHERE id = ? AND ativo = 1 FOR UPDATE', [$equipeId]);
                if (!$e) {
                    throw new ErroValidacao('Escolha uma equipe ativa.');
                }
            }
            $c = Db::linha('SELECT id, tipo, inicio, fim, status, equipe_id FROM compromissos WHERE id = ? FOR UPDATE', [$compromissoId]);
            if (!$c) {
                throw new ErroValidacao('Compromisso não encontrado.');
            }
            if ($e === null) {
                Db::q('UPDATE compromissos SET equipe_id = NULL, atualizado_em = ? WHERE id = ?', [agora_utc(), $compromissoId]);
                return 'Equipe retirada do compromisso.';
            }
            if (!in_array($c['tipo'], self::TIPOS_COMPROMISSO, true)) {
                throw new ErroValidacao('Só compromisso de montagem recebe equipe.');
            }
            if ($c['status'] === 'agendado') {
                self::exigirLivre((int) $e['id'], (string) $e['nome'], (string) $c['inicio'], $c['fim'], $compromissoId);
            }
            Db::q('UPDATE compromissos SET equipe_id = ?, atualizado_em = ? WHERE id = ?', [$equipeId, agora_utc(), $compromissoId]);
            return 'Montagem atribuída a: ' . $e['nome'] . '.';
        });
    }

    /**
     * Edição do compromisso pela agenda (troca de horário, de tipo ou volta para agendado): mesma trava da atribuição.
     * Sem a migration 017 grava como antes. Conflito → 409 com a mensagem (o compromisso não muda).
     */
    public static function atualizarCompromisso(int $id, array $d, string $voltar): void
    {
        if (!self::disponivel()) {
            CompromissoRepository::atualizar($id, $d);
            return;
        }
        $equipeAntes = Db::valor('SELECT equipe_id FROM compromissos WHERE id = ?', [$id]); // fora da transação: só para a ordem das travas
        try {
            Db::transacao(static function () use ($id, $d, $equipeAntes): void {
                // Equipe antes do compromisso (mesma ordem de atribuir)
                $e = $equipeAntes !== null ? Db::linha('SELECT id, nome FROM equipes_montagem WHERE id = ? FOR UPDATE', [(int) $equipeAntes]) : null;
                $c = Db::linha('SELECT id, tipo, inicio, fim, status, equipe_id FROM compromissos WHERE id = ? FOR UPDATE', [$id]);
                if ($c && (string) $c['equipe_id'] !== (string) $equipeAntes) {
                    throw new ErroValidacao('A equipe deste compromisso mudou agora há pouco. Atualize a tela e tente de novo.');
                }
                if ($c && $c['equipe_id'] !== null) {
                    $novo = $d + $c;
                    if (!in_array($novo['tipo'], self::TIPOS_COMPROMISSO, true)) {
                        $d['equipe_id'] = null; // deixou de ser montagem: sai da agenda da equipe
                    } elseif ($novo['status'] === 'agendado' && $e) {
                        self::exigirLivre((int) $e['id'], (string) $e['nome'], (string) $novo['inicio'], $novo['fim'], $id);
                    }
                }
                CompromissoRepository::atualizar($id, array_diff_key($d, ['equipe_id' => 1]));
                if (array_key_exists('equipe_id', $d)) {
                    Db::q('UPDATE compromissos SET equipe_id = NULL WHERE id = ?', [$id]);
                }
            });
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar, 409);
        }
    }

    /** Lança ErroValidacao se a equipe tem outro compromisso agendado que se sobrepõe (leitura travada). */
    private static function exigirLivre(int $equipeId, string $nome, string $inicio, ?string $fim, int $exceto): void
    {
        $fim ??= gmdate('Y-m-d H:i:s', strtotime($inicio . ' UTC') + CompromissoRepository::DURACAO_PADRAO_MIN * 60);
        $conf = Db::todas(
            "SELECT cp.id, cp.tipo, cp.inicio, COALESCE(cp.fim, DATE_ADD(cp.inicio, INTERVAL 60 MINUTE)) AS fim
             FROM compromissos cp
             WHERE cp.equipe_id = ? AND cp.id <> ? AND cp.status = 'agendado'
               AND cp.inicio < ? AND COALESCE(cp.fim, DATE_ADD(cp.inicio, INTERVAL 60 MINUTE)) > ?
             ORDER BY cp.inicio LIMIT 5 FOR UPDATE",
            [$equipeId, $exceto, $fim, $inicio]
        );
        if ($conf) {
            $lista = array_map(static fn($x) => (CompromissoRepository::TIPOS[$x['tipo']] ?? $x['tipo']) . ' de ' . data_br($x['inicio'], 'd/m H:i') . ' às ' . data_br($x['fim'], 'H:i'), $conf);
            throw new ErroValidacao('Horário ocupado: ' . $nome . ' já tem ' . implode('; ', $lista) . '. Escolha outro horário ou outra equipe.');
        }
    }

    /** Filtro da agenda por equipe (?equipe=ID) aplicado à lista já carregada. */
    public static function filtrarAgenda(array $itens, mixed $equipe): array
    {
        if (!is_string($equipe) || !ctype_digit($equipe) || !self::disponivel()) {
            return $itens;
        }
        return array_values(array_filter($itens, static fn($c) => (int) ($c['equipe_id'] ?? 0) === (int) $equipe));
    }

    /** Nome das equipes por id (cache da requisição), para os itens da agenda. */
    public static function nomes(): array
    {
        static $nomes = null;
        if ($nomes === null) {
            $nomes = [];
            if (self::disponivel()) {
                foreach (Db::todas('SELECT id, nome, ativo FROM equipes_montagem ORDER BY nome') as $e) {
                    $nomes[(int) $e['id']] = $e;
                }
            }
        }
        return $nomes;
    }

    // ------------------------------------------------------------------ checklist padrão

    public static function checklistItens(): array
    {
        $j = json_decode((string) ConfiguracaoRepository::get(self::CHAVE_CHECKLIST, '[]'), true);
        return is_array($j) ? array_values(array_filter($j, 'is_string')) : [];
    }

    /** Uma linha por item; vazias e repetidas saem. */
    public static function salvarChecklist(string $texto): int
    {
        $itens = [];
        foreach (preg_split('/\R/', $texto) ?: [] as $l) {
            $l = mb_substr(trim($l), 0, 120);
            if ($l !== '' && !in_array($l, $itens, true)) {
                $itens[] = $l;
            }
        }
        if (count($itens) > self::MAX_ITENS_CHECKLIST) {
            throw new ErroValidacao('O checklist aceita até ' . self::MAX_ITENS_CHECKLIST . ' itens.');
        }
        if (!$itens) {
            throw new ErroValidacao('Informe pelo menos um item do checklist.');
        }
        ConfiguracaoRepository::set(self::CHAVE_CHECKLIST, json_encode($itens, JSON_UNESCAPED_UNICODE));
        return count($itens);
    }
}

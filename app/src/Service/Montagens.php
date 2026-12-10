<?php
// Lote 4 (4.3): execução da montagem pelo celular (perfil montador) e termo de entrega.
// Acesso a uma montagem (compromisso tipo montagem):
// - montador: só da própria equipe (equipe ativa ligada ao usuário), só de HOJE (o horário cruza o dia de hoje no fuso
//   da loja) e nunca cancelada; qualquer outra coisa responde 404 (não revela se existe);
// - gestor: todas; vendedor: as dos próprios leads (escopo da agenda), para ver e imprimir o termo.
// Concluir: assinatura obrigatória (PNG validado em FotosObra), compromisso vira "realizado" e o pedido vai para
// "Montado" pelo fluxo de sempre (PosVenda::mudarStatus), que cria as tarefas da pós-montagem.
declare(strict_types=1);

final class Montagens
{
    public const MAX_FOTOS = 40;
    public const MOMENTOS = ['antes' => 'Antes', 'depois' => 'Depois'];

    private const SELECT = "SELECT cp.id, cp.tipo, cp.inicio, cp.fim, cp.status, cp.endereco, cp.observacao, cp.equipe_id, cp.pedido_id,
                cp.oportunidade_id, c.nome AS contato_nome, c.whatsapp, o.vendedor_id
         FROM compromissos cp
         LEFT JOIN oportunidades o ON o.id = cp.oportunidade_id
         LEFT JOIN contatos c ON c.id = o.contato_id";

    /** [inicioUtc, fimUtc) do dia de hoje no fuso da loja. */
    public static function hojeUtc(): array
    {
        $h = Periodo::hojeLocal();
        return Periodo::intervaloUtc($h, $h);
    }

    /** Montagens de hoje da equipe (não canceladas), por horário. */
    public static function doDia(int $equipeId): array
    {
        [$de, $ate] = self::hojeUtc();
        return Db::todas(
            "SELECT cp.id, cp.inicio, cp.fim, cp.status, cp.endereco, c.nome AS contato_nome, m.concluida_em
             FROM compromissos cp
             LEFT JOIN oportunidades o ON o.id = cp.oportunidade_id
             LEFT JOIN contatos c ON c.id = o.contato_id
             LEFT JOIN montagens m ON m.compromisso_id = cp.id
             WHERE cp.equipe_id = ? AND cp.tipo = 'montagem' AND cp.status <> 'cancelado'
               AND (cp.oportunidade_id IS NULL OR o.excluido_em IS NULL)
               AND cp.inicio < ? AND COALESCE(cp.fim, DATE_ADD(cp.inicio, INTERVAL 60 MINUTE)) > ?
             ORDER BY cp.inicio, cp.id LIMIT 50",
            [$equipeId, $ate, $de]
        );
    }

    /** Compromisso de montagem que o usuário pode abrir, ou null. */
    public static function compromisso(int $id): ?array
    {
        $c = Db::linha(self::SELECT . " WHERE cp.id = ? AND cp.tipo = 'montagem' AND (cp.oportunidade_id IS NULL OR o.excluido_em IS NULL)", [$id]);
        if (!$c) {
            return null;
        }
        if (AcessoMontador::ehMontador()) {
            $eq = EquipesMontagem::equipeDoUsuario((int) Auth::id());
            [$de, $ate] = self::hojeUtc();
            $fim = $c['fim'] ?? gmdate('Y-m-d H:i:s', strtotime($c['inicio'] . ' UTC') + 3600);
            if (!$eq || (int) $c['equipe_id'] !== (int) $eq['id'] || $c['status'] === 'cancelado' || !($c['inicio'] < $ate && $fim > $de)) {
                return null;
            }
            return $c;
        }
        if (Acesso::ehGestor()) {
            return $c;
        }
        return CompromissoRepository::buscar($id) ? $c : null; // vendedor: escopo da agenda
    }

    /** Registro da execução (cria na primeira vez). */
    public static function registro(array $c): array
    {
        $m = Db::linha('SELECT * FROM montagens WHERE compromisso_id = ?', [(int) $c['id']]);
        if ($m) {
            return $m;
        }
        Db::q('INSERT IGNORE INTO montagens (compromisso_id, pedido_id, equipe_id, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?)',
            [(int) $c['id'], self::pedidoId($c), $c['equipe_id'] !== null ? (int) $c['equipe_id'] : null, agora_utc(), agora_utc()]);
        return Db::linha('SELECT * FROM montagens WHERE compromisso_id = ?', [(int) $c['id']]);
    }

    /** Registro sem criar (termo, ficha do pedido). */
    public static function registroExistente(int $compromissoId): ?array
    {
        return Db::linha('SELECT * FROM montagens WHERE compromisso_id = ?', [$compromissoId]);
    }

    /** Ambientes da venda (nome do ambiente ou da linha); sem ambiente cadastrado, "Geral". */
    public static function ambientes(array $c): array
    {
        $nomes = [];
        if ($c['oportunidade_id'] !== null) {
            foreach (AmbienteRepository::daOportunidade((int) $c['oportunidade_id']) as $i => $a) {
                $n = trim((string) ($a['descricao'] ?: $a['linha'] ?: 'Ambiente ' . ($i + 1)));
                $n = mb_substr($n, 0, 80);
                while (in_array($n, $nomes, true)) {
                    $n = mb_substr($n, 0, 74) . ' (' . ($i + 1) . ')';
                }
                $nomes[] = $n;
            }
        }
        return $nomes ?: ['Geral'];
    }

    /** Checklist atual: [ambiente => [item => 0|1]]. Concluída: o que foi gravado; aberta: itens do padrão de hoje. */
    public static function checklist(array $m, array $ambientes): array
    {
        $salvo = json_decode((string) ($m['checklist_json'] ?? ''), true);
        $salvo = is_array($salvo) ? $salvo : [];
        if ($m['concluida_em'] !== null) {
            return $salvo;
        }
        $itens = EquipesMontagem::checklistItens();
        $r = [];
        foreach ($ambientes as $a) {
            foreach ($itens as $it) {
                $r[$a][$it] = !empty($salvo[$a][$it]) ? 1 : 0;
            }
        }
        return $r;
    }

    /** POST do checklist: marcados[ambienteIdx][itemIdx]=1 (índices, para não depender do texto). */
    public static function salvarChecklist(array $m, array $ambientes, mixed $marcados, string $obs): void
    {
        self::exigirAberta($m);
        $marcados = is_array($marcados) ? $marcados : [];
        $itens = EquipesMontagem::checklistItens();
        $r = [];
        foreach ($ambientes as $ai => $a) {
            foreach ($itens as $ii => $it) {
                $r[$a][$it] = isset($marcados[$ai]) && is_array($marcados[$ai]) && !empty($marcados[$ai][$ii]) ? 1 : 0;
            }
        }
        Db::q('UPDATE montagens SET checklist_json = ?, observacao = ?, atualizado_em = ? WHERE id = ? AND concluida_em IS NULL',
            [json_encode($r, JSON_UNESCAPED_UNICODE), $obs !== '' ? $obs : null, agora_utc(), (int) $m['id']]);
    }

    public static function fotos(int $montagemId): array
    {
        return Db::todas('SELECT id, momento, ambiente, tamanho, criado_em FROM montagem_fotos WHERE montagem_id = ? ORDER BY momento = \'depois\', id', [$montagemId]);
    }

    public static function foto(int $montagemId, int $fotoId): ?array
    {
        return Db::linha('SELECT * FROM montagem_fotos WHERE id = ? AND montagem_id = ?', [$fotoId, $montagemId]);
    }

    /** Recebe fotos (antes/depois) de um ambiente. Devolve quantas gravou. */
    public static function receberFotos(array $m, array $files, string $momento, string $ambiente, array $ambientes): int
    {
        self::exigirAberta($m);
        if (!isset(self::MOMENTOS[$momento])) {
            throw new ErroValidacao('Escolha se a foto é de antes ou de depois.');
        }
        if ($ambiente !== '' && !in_array($ambiente, $ambientes, true)) {
            throw new ErroValidacao('Ambiente inválido.');
        }
        $lista = FotosObra::normalizar($files);
        if (!$lista) {
            throw new ErroValidacao('Escolha pelo menos uma foto.');
        }
        $ja = (int) Db::valor('SELECT COUNT(*) FROM montagem_fotos WHERE montagem_id = ?', [(int) $m['id']]);
        if ($ja + count($lista) > self::MAX_FOTOS) {
            throw new ErroValidacao('Cada montagem aceita até ' . self::MAX_FOTOS . ' fotos (já tem ' . $ja . ').');
        }
        $n = 0;
        foreach ($lista as $up) {
            [$rel, $bytes] = FotosObra::gravar($up, 'montagem');
            Db::q('INSERT INTO montagem_fotos (montagem_id, momento, ambiente, arquivo, tamanho, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [(int) $m['id'], $momento, $ambiente !== '' ? $ambiente : null, $rel, $bytes, Auth::id(), agora_utc()]);
            $n++;
        }
        return $n;
    }

    public static function apagarFoto(array $m, int $fotoId): bool
    {
        self::exigirAberta($m);
        $f = self::foto((int) $m['id'], $fotoId);
        if (!$f) {
            return false;
        }
        Db::q('DELETE FROM montagem_fotos WHERE id = ?', [$fotoId]);
        FotosObra::apagar((string) $f['arquivo']);
        return true;
    }

    /**
     * Conclui: grava a assinatura, trava o registro (uma conclusão só), marca o compromisso como realizado e leva o
     * pedido para Montado pelo fluxo normal. Devolve aviso extra (texto) quando o pedido não pôde mudar.
     */
    public static function concluir(array $c, array $m, string $assinatura, string $nome): string
    {
        self::exigirAberta($m);
        if ($nome === '') {
            throw new ErroValidacao('Informe o nome de quem assinou pelo cliente.');
        }
        $rel = FotosObra::gravarAssinatura($assinatura);
        try {
            Db::transacao(static function () use ($c, $m, $rel, $nome): void {
                $agora = Db::valor('SELECT concluida_em FROM montagens WHERE id = ? FOR UPDATE', [(int) $m['id']]);
                if ($agora !== null) {
                    throw new ErroValidacao('Esta montagem já foi concluída.');
                }
                // equipe_id: a do compromisso na conclusão (o registro pode ter sido criado antes de o gestor escolher a equipe)
                Db::q('UPDATE montagens SET assinatura_arquivo = ?, assinatura_nome = ?, concluida_em = ?, concluida_por = ?, pedido_id = COALESCE(pedido_id, ?), equipe_id = COALESCE(?, equipe_id), atualizado_em = ? WHERE id = ?',
                    [$rel, $nome, agora_utc(), Auth::id(), self::pedidoId($c), $c['equipe_id'] !== null ? (int) $c['equipe_id'] : null, agora_utc(), (int) $m['id']]);
                Db::q("UPDATE compromissos SET status = 'realizado', status_em = ?, status_por = ?, status_motivo = NULL, atualizado_em = ? WHERE id = ? AND status = 'agendado'",
                    [agora_utc(), Auth::id(), agora_utc(), (int) $c['id']]);
            });
        } catch (Throwable $e) {
            FotosObra::apagar($rel);
            throw $e;
        }
        Auditoria::registrar('montagem_concluida', 'compromissos', (int) $c['id'], ['montagem' => (int) $m['id'], 'equipe' => $c['equipe_id']]);
        try {
            PosVenda::confirmacaoDoCompromisso((int) $c['id']); // tira a tarefa de confirmação que ficou aberta
        } catch (Throwable $e) {
            Log::erro('Falha na tarefa de confirmação após a montagem', ['compromisso' => (int) $c['id'], 'msg' => $e->getMessage()]);
        }
        $pid = self::pedidoId($c);
        $p = $pid ? Db::linha('SELECT * FROM pedidos WHERE id = ?', [$pid]) : null;
        if (!$p) {
            return ' Não há pedido ligado a esta montagem: o gestor atualiza o pedido à mão.';
        }
        $ordem = array_keys(PedidoRepository::STATUS);
        if ($p['cancelado_em'] !== null || array_search($p['status'], $ordem, true) >= array_search('montado', $ordem, true)) {
            return '';
        }
        try {
            PosVenda::mudarStatus($p, 'montado');
        } catch (ErroValidacao $e) {
            Log::aviso('Pedido não foi para Montado na conclusão da montagem', ['pedido' => $pid, 'msg' => $e->getMessage()]);
            return ' O pedido não mudou para Montado (' . $e->getMessage() . ').';
        }
        return '';
    }

    /** Dados do termo de entrega. */
    public static function termo(array $c, array $m): array
    {
        $amb = self::ambientes($c);
        $equipe = $m['equipe_id'] !== null ? EquipesMontagem::buscar((int) $m['equipe_id']) : null;
        $membros = $equipe ? Db::todas('SELECT nome FROM equipe_membros WHERE equipe_id = ? ORDER BY nome', [(int) $equipe['id']]) : [];
        $pedido = $m['pedido_id'] !== null ? Db::linha('SELECT id, numero FROM pedidos WHERE id = ?', [(int) $m['pedido_id']]) : null;
        return [
            'c' => $c, 'm' => $m, 'ambientes' => $amb, 'checklist' => self::checklist($m, $amb), 'fotos' => self::fotos((int) $m['id']),
            'equipe' => $equipe, 'membros' => array_column($membros, 'nome'), 'pedido' => $pedido,
            'montador' => $m['concluida_por'] !== null ? (string) Db::valor('SELECT nome FROM usuarios WHERE id = ?', [(int) $m['concluida_por']]) : '',
            'assinatura' => FotosObra::dataUri($m['assinatura_arquivo']),
            'empresa' => array_map(static fn($k) => (string) ConfiguracaoRepository::get($k, ''), array_combine(PropostaDocumento::CAMPOS_EMPRESA, PropostaDocumento::CAMPOS_EMPRESA)),
            'logo' => PropostaImagens::logoDataUri(),
        ];
    }

    /** Montagens (com registro) de um pedido, para a ficha do pedido. */
    public static function doPedido(int $pedidoId, int $oportunidadeId): array
    {
        return Db::todas(
            "SELECT cp.id, cp.inicio, cp.status, cp.equipe_id, e.nome AS equipe_nome, m.concluida_em, m.assinatura_nome
             FROM compromissos cp LEFT JOIN montagens m ON m.compromisso_id = cp.id LEFT JOIN equipes_montagem e ON e.id = cp.equipe_id
             WHERE cp.tipo = 'montagem' AND (cp.pedido_id = ? OR cp.oportunidade_id = ?) ORDER BY cp.inicio DESC LIMIT 20",
            [$pedidoId, $oportunidadeId]
        );
    }

    private static function pedidoId(array $c): ?int
    {
        if ($c['pedido_id'] !== null) {
            return (int) $c['pedido_id'];
        }
        if ($c['oportunidade_id'] === null) {
            return null;
        }
        $p = PedidoRepository::daOportunidadeSistema((int) $c['oportunidade_id']);
        return $p ? (int) $p['id'] : null;
    }

    private static function exigirAberta(array $m): void
    {
        if ($m['concluida_em'] !== null) {
            throw new ErroValidacao('Esta montagem já foi concluída: o termo de entrega não muda mais.');
        }
    }
}

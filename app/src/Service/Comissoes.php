<?php
// Lote 3 (v1.3.0), item 3.2: comissão sobre o valor RECEBIDO (padrão de negócio da usuária).
// - Percentual por vendedor (tabela comissao_percentual, Configurações > Padrões de venda; padrão 0% = sem comissão).
// - Cada recebimento gera UMA linha (chave única recebimento + tipo): base = valor recebido, % do vendedor do lead
//   naquele momento, valor arredondado ao centavo, status pendente, competência = mês do recebimento.
// - Estorno do recebimento: comissão pendente → estornada; comissão já paga → linha "estorno" negativa e pendente na
//   competência do estorno (desconta no próximo pagamento). Venda cancelada: comissões pendentes → estornadas.
// - Extrato mensal: o vendedor vê só as dele; o gestor vê todas e marca como paga.
declare(strict_types=1);

final class Comissoes
{
    public const STATUS = ['pendente' => 'Pendente', 'paga' => 'Paga', 'estornada' => 'Estornada'];

    /** Percentual do usuário em centésimos de ponto (550 = 5,5%). */
    public static function percentual(?int $usuarioId): int
    {
        if ($usuarioId === null) {
            return 0;
        }
        return Dinheiro::doBanco(Db::valor('SELECT percentual FROM comissao_percentual WHERE usuario_id = ?', [$usuarioId]));
    }

    /** [usuario_id => centésimos] de todos os usuários com percentual gravado. */
    public static function percentuais(): array
    {
        $r = [];
        foreach (Db::todas('SELECT usuario_id, percentual FROM comissao_percentual') as $l) {
            $r[(int) $l['usuario_id']] = Dinheiro::doBanco($l['percentual']);
        }
        return $r;
    }

    /** Grava os percentuais vindos de Padrões de venda ($valores: usuario_id => texto). Lança ErroValidacao. */
    public static function salvarPercentuais(array $valores, int $usuario): array
    {
        $ativos = array_map('intval', array_column(Db::todas('SELECT id FROM usuarios WHERE ativo = 1'), 'id'));
        $antes = self::percentuais();
        $mudou = [];
        $novos = [];
        foreach ($valores as $uid => $txt) {
            $uid = (int) $uid;
            if (!in_array($uid, $ativos, true) || !is_string($txt)) {
                continue;
            }
            $pct = Dinheiro::percentualDoTexto(mb_substr($txt, 0, 8));
            if ($pct === null) {
                throw new ErroValidacao('Comissão: informe um percentual entre 0 e 100.');
            }
            $novos[$uid] = $pct;
        }
        foreach ($novos as $uid => $pct) {
            if (($antes[$uid] ?? 0) === $pct) {
                continue;
            }
            Db::q(
                'INSERT INTO comissao_percentual (usuario_id, percentual, atualizado_por, atualizado_em) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE percentual = VALUES(percentual), atualizado_por = VALUES(atualizado_por), atualizado_em = VALUES(atualizado_em)',
                [$uid, Dinheiro::paraBanco($pct), $usuario, agora_utc()]
            );
            $mudou[$uid] = ['de' => Dinheiro::paraBanco($antes[$uid] ?? 0), 'para' => Dinheiro::paraBanco($pct)];
        }
        if ($mudou) {
            Auditoria::registrar('comissao_percentual', 'usuarios', null, $mudou, $usuario);
        }
        return $mudou;
    }

    /** Recebimento novo → linha de comissão (idempotente). Chamado dentro da transação do recebimento. */
    public static function aoReceber(int $recId): bool
    {
        $r = Db::linha(
            'SELECT r.id, r.pedido_id, r.data_recebimento, r.valor, o.vendedor_id FROM financeiro_recebimentos r
             JOIN pedidos p ON p.id = r.pedido_id JOIN oportunidades o ON o.id = p.oportunidade_id WHERE r.id = ? AND r.estornado_em IS NULL',
            [$recId]
        );
        if (!$r || $r['vendedor_id'] === null) {
            return false;
        }
        $pct = self::percentual((int) $r['vendedor_id']);
        if ($pct <= 0) {
            return false;
        }
        $base = Dinheiro::doBanco($r['valor']);
        return Db::q(
            "INSERT INTO comissoes (recebimento_id, tipo, pedido_id, vendedor_id, base, percentual, valor, status, competencia, criado_em)
             VALUES (?, 'comissao', ?, ?, ?, ?, ?, 'pendente', ?, ?) ON DUPLICATE KEY UPDATE id = id",
            [$recId, (int) $r['pedido_id'], (int) $r['vendedor_id'], Dinheiro::paraBanco($base), Dinheiro::paraBanco($pct),
                Dinheiro::paraBanco(Dinheiro::aplicarPercentual($base, $pct)), substr((string) $r['data_recebimento'], 0, 7), agora_utc()]
        )->rowCount() === 1;
    }

    /** Recebimento estornado → comissão estornada (pendente) ou linha negativa (já paga). */
    public static function aoEstornarRecebimento(int $recId, string $motivo): void
    {
        $c = Db::linha("SELECT * FROM comissoes WHERE recebimento_id = ? AND tipo = 'comissao' FOR UPDATE", [$recId]);
        if (!$c) {
            return;
        }
        if ($c['status'] === 'pendente') {
            Db::q("UPDATE comissoes SET status = 'estornada', estornada_em = ?, estorno_motivo = ? WHERE id = ? AND status = 'pendente'", [agora_utc(), mb_substr($motivo, 0, 255), (int) $c['id']]);
        } elseif ($c['status'] === 'paga') {
            Db::q(
                "INSERT INTO comissoes (recebimento_id, tipo, pedido_id, vendedor_id, base, percentual, valor, status, competencia, estorno_motivo, criado_em)
                 VALUES (?, 'estorno', ?, ?, ?, ?, ?, 'pendente', ?, ?, ?) ON DUPLICATE KEY UPDATE id = id",
                [$recId, (int) $c['pedido_id'], $c['vendedor_id'], Dinheiro::paraBanco(-Dinheiro::doBanco($c['base'])), $c['percentual'],
                    Dinheiro::paraBanco(-Dinheiro::doBanco($c['valor'])), (new DateTimeImmutable('now', fuso_exibicao()))->format('Y-m'), mb_substr($motivo, 0, 255), agora_utc()]
            );
        }
    }

    /** Venda cancelada: comissões pendentes do pedido → estornadas. Devolve quantas. */
    public static function estornarPendentesDoPedido(int $pedidoId, string $motivo): int
    {
        return Db::q(
            "UPDATE comissoes SET status = 'estornada', estornada_em = ?, estorno_motivo = ? WHERE pedido_id = ? AND tipo = 'comissao' AND status = 'pendente'",
            [agora_utc(), mb_substr($motivo, 0, 255), $pedidoId]
        )->rowCount();
    }

    /** Extrato do mês (competência), no escopo: vendedor só as dele; gestor todas ou de um vendedor. */
    public static function extrato(string $mes, int $vendedor = 0): array
    {
        $w = 'c.competencia = ?';
        $p = [$mes];
        if (!Acesso::ehGestor()) {
            $w .= ' AND c.vendedor_id = ?';
            $p[] = (int) Auth::id();
        } elseif ($vendedor > 0) {
            $w .= ' AND c.vendedor_id = ?';
            $p[] = $vendedor;
        }
        $linhas = Db::todas(
            "SELECT c.*, r.data_recebimento, r.forma, p.numero AS pedido_numero, ct.nome AS cliente, u.nome AS vendedor, up.nome AS paga_por_nome
             FROM comissoes c JOIN financeiro_recebimentos r ON r.id = c.recebimento_id JOIN pedidos p ON p.id = c.pedido_id
             JOIN oportunidades o ON o.id = p.oportunidade_id JOIN contatos ct ON ct.id = o.contato_id
             LEFT JOIN usuarios u ON u.id = c.vendedor_id LEFT JOIN usuarios up ON up.id = c.paga_por
             WHERE $w ORDER BY u.nome, r.data_recebimento, c.id LIMIT 2000",
            $p
        );
        $tot = ['pendente' => 0, 'paga' => 0, 'estornada' => 0, 'base' => 0];
        $porVendedor = [];
        foreach ($linhas as $l) {
            $v = Dinheiro::doBanco($l['valor']);
            $tot[$l['status']] = ($tot[$l['status']] ?? 0) + $v;
            if ($l['status'] !== 'estornada') {
                $tot['base'] += Dinheiro::doBanco($l['base']);
                $k = (int) $l['vendedor_id'];
                $porVendedor[$k] ??= ['nome' => (string) ($l['vendedor'] ?? 'sem vendedor'), 'pendente' => 0, 'paga' => 0];
                $porVendedor[$k][$l['status']] += $v;
            }
        }
        return ['linhas' => $linhas, 'totais' => $tot, 'porVendedor' => $porVendedor];
    }

    /** Gestor: marca como pagas as comissões pendentes escolhidas. Devolve quantas. */
    public static function marcarPagas(array $ids, int $usuario): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
        if (!$ids) {
            return 0;
        }
        $ids = array_slice($ids, 0, 2000);
        $marc = implode(',', array_fill(0, count($ids), '?'));
        $n = Db::q(
            "UPDATE comissoes SET status = 'paga', paga_em = ?, paga_por = ? WHERE id IN ($marc) AND status = 'pendente'",
            array_merge([agora_utc(), $usuario], $ids)
        )->rowCount();
        if ($n > 0) {
            Auditoria::registrar('comissoes_pagas', 'comissoes', null, ['ids' => $ids, 'marcadas' => $n], $usuario);
        }
        return $n;
    }
}

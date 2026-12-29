<?php
// Lote 3 (v1.3.0), item 3.1: financeiro do pedido. O CRM só REGISTRA: entrada e parcelas combinadas com o cliente
// (vencimento, valor, forma) e os recebimentos (data, valor, forma). Não cobra, não emite boleto e não envia mensagem.
// Regras (todas calculadas no servidor, em centavos inteiros: Dinheiro):
// - Saldo = valor da venda (oportunidades.valor_venda) − recebimentos não estornados.
// - Os recebimentos cobrem as parcelas em ordem (entrada primeiro, depois vencimento): a parcela coberta por inteiro
//   fica "paga" (paga_em = data do recebimento que a completou). Assim um pagamento parcial abate da próxima parcela.
// - Refazer o plano: as parcelas abertas viram "canceladas" (não são apagadas) e o plano novo divide o que falta
//   (venda − parcelas já pagas − entrada); os centavos que sobram vão para as primeiras parcelas.
// - Recebimento nunca é apagado: o gestor estorna (estornado_em + motivo) e a comissão dele é estornada (Comissoes).
// - Venda cancelada (pedido com cancelado_em): parcelas abertas viram canceladas e a comissão pendente é estornada
//   (cron a cada hora e ao abrir o pedido). Nada novo pode ser lançado em pedido cancelado.
// - Aviso: parcela aberta que vence em até N dias (Padrões de venda, padrão 3) ou já venceu → UMA tarefa por parcela e
//   vencimento para o vendedor do lead (sem vendedor ou vendedor com perfil comercial: gestor), chave fin_parc:{id}:{vencimento}. Parcela paga conclui a
//   tarefa; cancelada cancela.
declare(strict_types=1);

final class Financeiro
{
    public const FORMAS = ['pix' => 'Pix', 'boleto' => 'Boleto', 'cartao' => 'Cartão', 'dinheiro' => 'Dinheiro'];
    public const CHAVE_DIAS = 'financeiro_dias_aviso';
    public const DIAS_PADRAO = 3;
    public const MAX_PARCELAS = 60;
    private const AUTOMACAO = 'fin_parcela';

    public static function diasAviso(): int
    {
        $d = (int) ConfiguracaoRepository::get(self::CHAVE_DIAS, (string) self::DIAS_PADRAO);
        return max(0, min(30, $d));
    }

    /** Valor da venda do pedido, em centavos (0 = sem valor). */
    public static function valorVenda(array $p): int
    {
        return Dinheiro::doBanco(Db::valor('SELECT valor_venda FROM oportunidades WHERE id = ?', [(int) $p['oportunidade_id']]));
    }

    /** Dados do bloco "Financeiro" do pedido (o pedido já veio do escopo do usuário). */
    public static function resumo(array $p): array
    {
        $id = (int) $p['id'];
        if ($p['cancelado_em'] !== null) {
            self::sincronizarCancelamento($id);
        }
        $parcelas = Db::todas('SELECT * FROM financeiro_parcelas WHERE pedido_id = ? ORDER BY status = \'cancelada\', numero, vencimento, id LIMIT 300', [$id]);
        $receb = Db::todas(
            'SELECT r.*, u.nome AS criado_por_nome, ue.nome AS estornado_por_nome FROM financeiro_recebimentos r
             LEFT JOIN usuarios u ON u.id = r.criado_por LEFT JOIN usuarios ue ON ue.id = r.estornado_por
             WHERE r.pedido_id = ? ORDER BY r.data_recebimento DESC, r.id DESC LIMIT 300',
            [$id]
        );
        $venda = self::valorVenda($p);
        $recebido = 0;
        foreach ($receb as $r) {
            if ($r['estornado_em'] === null) {
                $recebido += Dinheiro::doBanco($r['valor']);
            }
        }
        $planejado = 0;
        $emAberto = 0;
        $hoje = Periodo::hojeLocal();
        $atrasado = 0;
        foreach ($parcelas as &$x) {
            if ($x['status'] === 'cancelada') {
                continue;
            }
            $planejado += Dinheiro::doBanco($x['valor']);
            $falta = Dinheiro::doBanco($x['valor']) - Dinheiro::doBanco($x['recebido']);
            $x['falta'] = $falta;
            if ($x['status'] === 'aberta') {
                $emAberto += $falta;
                if ($x['vencimento'] < $hoje) {
                    $atrasado += $falta;
                }
            }
        }
        unset($x);
        return [
            'venda' => $venda, 'recebido' => $recebido, 'saldo' => $venda - $recebido, 'planejado' => $planejado,
            'aProgramar' => $venda - $recebido - $emAberto, 'atrasado' => $atrasado, 'parcelas' => $parcelas, 'recebimentos' => $receb,
            'cancelado' => $p['cancelado_em'] !== null, 'hoje' => $hoje, 'numParcelas' => self::numParcelas($parcelas),
        ];
    }

    private static function numParcelas(array $parcelas): int
    {
        $n = 0;
        foreach ($parcelas as $x) {
            if ($x['status'] !== 'cancelada' && $x['tipo'] === 'parcela') {
                $n = max($n, (int) $x['numero']);
            }
        }
        return $n;
    }

    /**
     * Plano: entrada (valor, data, forma) + n parcelas mensais a partir do 1º vencimento. Devolve quantas linhas criou.
     * $d: entrada (centavos), entrada_data, entrada_forma, qtd, primeiro, forma. Lança ErroValidacao.
     */
    public static function gerarPlano(array $p, array $d, int $usuario): int
    {
        self::exigirAtivo($p);
        $venda = self::valorVenda($p);
        if ($venda <= 0) {
            throw new ErroValidacao('A venda está sem valor. Corrija o valor da venda na ficha do cliente antes de montar o plano.');
        }
        $entrada = (int) $d['entrada'];
        $qtd = (int) $d['qtd'];
        if ($entrada < 0 || $qtd < 0 || $qtd > self::MAX_PARCELAS) {
            throw new ErroValidacao('Confira a entrada e a quantidade de parcelas (até ' . self::MAX_PARCELAS . ').', ['entrada', 'qtd']);
        }
        if ($entrada === 0 && $qtd === 0) {
            throw new ErroValidacao('Informe a entrada ou a quantidade de parcelas.', ['entrada', 'qtd']);
        }
        if ($entrada > 0 && (!Periodo::dataValida((string) $d['entrada_data']) || !isset(self::FORMAS[$d['entrada_forma']]))) {
            throw new ErroValidacao('Entrada: informe a data e a forma de pagamento.', ['entrada_data', 'entrada_forma']);
        }
        if ($qtd > 0 && (!Periodo::dataValida((string) $d['primeiro']) || !isset(self::FORMAS[$d['forma']]))) {
            throw new ErroValidacao('Parcelas: informe o 1º vencimento e a forma de pagamento.', ['primeiro', 'forma']);
        }
        foreach (['entrada_data', 'primeiro'] as $c) {
            if (($d[$c] ?? '') !== '' && Periodo::dataValida((string) $d[$c]) && ($d[$c] < '2000-01-01' || $d[$c] > '2100-12-31')) {
                throw new ErroValidacao('Data fora do intervalo aceito.', [$c]);
            }
        }
        $id = (int) $p['id'];
        $criadas = Db::transacao(static function () use ($id, $venda, $entrada, $qtd, $d, $usuario): int {
            Db::linha('SELECT id FROM pedidos WHERE id = ? FOR UPDATE', [$id]);
            self::recalcular($id);
            $pagas = Dinheiro::doBanco(Db::valor("SELECT COALESCE(SUM(valor), 0) FROM financeiro_parcelas WHERE pedido_id = ? AND status = 'paga'", [$id]));
            $aParcelar = $venda - $pagas - $entrada;
            if ($aParcelar < 0) {
                throw new ErroValidacao('A entrada passa do que falta da venda (' . Dinheiro::br($venda - $pagas) . ').', ['entrada']);
            }
            if ($qtd > 0 && $aParcelar < $qtd) {
                throw new ErroValidacao('Não sobra valor para dividir em parcelas: diminua a entrada ou deixe 0 parcelas.', ['qtd']);
            }
            Db::q(
                "UPDATE financeiro_parcelas SET status = 'cancelada', cancelada_em = ?, cancelada_motivo = 'Plano refeito' WHERE pedido_id = ? AND status = 'aberta'",
                [agora_utc(), $id]
            );
            $ins = 'INSERT INTO financeiro_parcelas (pedido_id, tipo, numero, vencimento, valor, forma, status, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, \'aberta\', ?, ?)';
            $n = 0;
            if ($entrada > 0) {
                Db::q($ins, [$id, 'entrada', 0, $d['entrada_data'], Dinheiro::paraBanco($entrada), $d['entrada_forma'], $usuario, agora_utc()]);
                $n++;
            }
            if ($qtd > 0) {
                $base = new DateTimeImmutable((string) $d['primeiro']);
                $dia = (int) $base->format('d');
                foreach (Dinheiro::dividir($aParcelar, $qtd) as $i => $valor) {
                    Db::q($ins, [$id, 'parcela', $i + 1, self::somarMeses($base, $i, $dia), Dinheiro::paraBanco($valor), $d['forma'], $usuario, agora_utc()]);
                    $n++;
                }
            }
            self::recalcular($id);
            return $n;
        });
        self::tarefasDoPedido($id);
        Auditoria::registrar('financeiro_plano', 'pedidos', $id, [
            'entrada' => Dinheiro::paraBanco($entrada), 'entrada_data' => $entrada > 0 ? $d['entrada_data'] : null, 'parcelas' => $qtd,
            'primeiro_vencimento' => $qtd > 0 ? $d['primeiro'] : null, 'forma' => $qtd > 0 ? $d['forma'] : null, 'linhas' => $criadas,
        ], $usuario);
        return $criadas;
    }

    /** Mesmo dia do mês, n meses depois (dia 31 em mês curto cai no último dia). */
    public static function somarMeses(DateTimeImmutable $base, int $meses, int $dia): string
    {
        $m = $base->modify('first day of this month')->modify('+' . $meses . ' months');
        return $m->format('Y-m-') . str_pad((string) min($dia, (int) $m->format('t')), 2, '0', STR_PAD_LEFT);
    }

    /** Registra um recebimento. $d: data, valor (centavos), forma, observacao. Devolve o id. Lança ErroValidacao. */
    public static function registrarRecebimento(array $p, array $d, int $usuario): int
    {
        self::exigirAtivo($p);
        $valor = (int) $d['valor'];
        $data = (string) $d['data'];
        if (!Periodo::dataValida($data) || $data < '2000-01-01') {
            throw new ErroValidacao('Informe a data do recebimento.', ['data']);
        }
        if ($data > Periodo::hojeLocal()) {
            throw new ErroValidacao('A data do recebimento não pode ser no futuro (o que ainda vai entrar fica nas parcelas).', ['data']);
        }
        if (!isset(self::FORMAS[$d['forma']])) {
            throw new ErroValidacao('Escolha a forma de pagamento.', ['forma']);
        }
        if ($valor <= 0) {
            throw new ErroValidacao('Informe o valor recebido.', ['valor']);
        }
        $id = (int) $p['id'];
        $venda = self::valorVenda($p);
        if ($venda <= 0) {
            throw new ErroValidacao('A venda está sem valor. Corrija o valor da venda na ficha do cliente.');
        }
        $recId = Db::transacao(static function () use ($id, $venda, $valor, $data, $d, $usuario): int {
            Db::linha('SELECT id FROM pedidos WHERE id = ? FOR UPDATE', [$id]);
            $recebido = Dinheiro::doBanco(Db::valor('SELECT COALESCE(SUM(valor), 0) FROM financeiro_recebimentos WHERE pedido_id = ? AND estornado_em IS NULL', [$id]));
            if ($valor > $venda - $recebido) {
                throw new ErroValidacao('O valor passa do saldo da venda (' . Dinheiro::br($venda - $recebido) . ').', ['valor']);
            }
            $parcela = Db::valor("SELECT id FROM financeiro_parcelas WHERE pedido_id = ? AND status = 'aberta' ORDER BY id LIMIT 1", [$id]);
            Db::q(
                'INSERT INTO financeiro_recebimentos (pedido_id, parcela_id, data_recebimento, valor, forma, observacao, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $parcela !== null ? (int) $parcela : null, $data, Dinheiro::paraBanco($valor), $d['forma'], ($d['observacao'] ?? '') !== '' ? $d['observacao'] : null, $usuario, agora_utc()]
            );
            $recId = Db::ultimoId();
            self::recalcular($id);
            Comissoes::aoReceber($recId);
            return $recId;
        });
        self::tarefasDoPedido($id);
        Auditoria::registrar('financeiro_recebimento', 'pedidos', $id, ['recebimento' => $recId, 'data' => $data, 'valor' => Dinheiro::paraBanco($valor), 'forma' => $d['forma']], $usuario);
        return $recId;
    }

    /** Estorno (só gestor; a tela confere): marca o recebimento, refaz as parcelas e estorna a comissão. */
    public static function estornarRecebimento(array $p, int $recId, string $motivo, int $usuario): void
    {
        $id = (int) $p['id'];
        if (mb_strlen(trim($motivo)) < 3) {
            throw new ErroValidacao('Informe o motivo do estorno.', ['motivo']);
        }
        Db::transacao(static function () use ($id, $recId, $motivo, $usuario): void {
            Db::linha('SELECT id FROM pedidos WHERE id = ? FOR UPDATE', [$id]); // mesma trava do recebimento e do plano
            $r = Db::linha('SELECT id, estornado_em FROM financeiro_recebimentos WHERE id = ? AND pedido_id = ? FOR UPDATE', [$recId, $id]);
            if (!$r) {
                throw new ErroValidacao('Recebimento não encontrado.');
            }
            if ($r['estornado_em'] !== null) {
                throw new ErroValidacao('Este recebimento já foi estornado.');
            }
            Db::q('UPDATE financeiro_recebimentos SET estornado_em = ?, estornado_por = ?, estorno_motivo = ? WHERE id = ?', [agora_utc(), $usuario, mb_substr($motivo, 0, 255), $recId]);
            self::recalcular($id);
            Comissoes::aoEstornarRecebimento($recId, 'Recebimento estornado: ' . mb_substr($motivo, 0, 200));
        });
        self::tarefasDoPedido($id);
        Auditoria::registrar('financeiro_estorno', 'pedidos', $id, ['recebimento' => $recId, 'motivo' => mb_substr($motivo, 0, 255)], $usuario);
    }

    /**
     * Distribui os recebimentos (em ordem de data) pelas parcelas não canceladas na ordem em que foram lançadas (id):
     * dentro de um plano é entrada e depois vencimento; as pagas de um plano anterior vêm antes do plano refeito, para
     * que refazer o plano nunca reabra parcela já paga. Grava recebido, status e paga_em. Chamar na transação, com o pedido travado.
     */
    public static function recalcular(int $pedidoId): void
    {
        $receb = Db::todas('SELECT data_recebimento, valor FROM financeiro_recebimentos WHERE pedido_id = ? AND estornado_em IS NULL ORDER BY data_recebimento, id', [$pedidoId]);
        $fila = [];
        foreach ($receb as $r) {
            $fila[] = [Dinheiro::doBanco($r['valor']), (string) $r['data_recebimento']];
        }
        $i = 0;
        $sobra = $fila[0][0] ?? 0;
        foreach (Db::todas("SELECT id, valor, recebido, status, paga_em FROM financeiro_parcelas WHERE pedido_id = ? AND status <> 'cancelada' ORDER BY id", [$pedidoId]) as $x) {
            $precisa = Dinheiro::doBanco($x['valor']);
            $cobriu = 0;
            $ultimaData = null;
            while ($cobriu < $precisa && $i < count($fila)) {
                $usa = min($sobra, $precisa - $cobriu);
                $cobriu += $usa;
                $sobra -= $usa;
                $ultimaData = $fila[$i][1];
                if ($sobra === 0) {
                    $i++;
                    $sobra = $fila[$i][0] ?? 0;
                }
            }
            $status = $cobriu >= $precisa ? 'paga' : 'aberta';
            $pagaEm = $status === 'paga' ? $ultimaData : null;
            if (Dinheiro::doBanco($x['recebido']) !== $cobriu || $x['status'] !== $status || $x['paga_em'] !== $pagaEm) {
                Db::q('UPDATE financeiro_parcelas SET recebido = ?, status = ?, paga_em = ? WHERE id = ?', [Dinheiro::paraBanco($cobriu), $status, $pagaEm, (int) $x['id']]);
            }
        }
    }

    /** Venda cancelada: parcelas abertas → canceladas; comissão pendente → estornada. Idempotente. */
    public static function sincronizarCancelamento(int $pedidoId): int
    {
        $n = Db::q(
            "UPDATE financeiro_parcelas fp JOIN pedidos p ON p.id = fp.pedido_id
             SET fp.status = 'cancelada', fp.cancelada_em = ?, fp.cancelada_motivo = 'Venda cancelada'
             WHERE fp.pedido_id = ? AND fp.status = 'aberta' AND p.cancelado_em IS NOT NULL",
            [agora_utc(), $pedidoId]
        )->rowCount();
        $c = (int) Db::valor('SELECT cancelado_em IS NOT NULL FROM pedidos WHERE id = ?', [$pedidoId]) === 1
            ? Comissoes::estornarPendentesDoPedido($pedidoId, 'Venda cancelada') : 0;
        if ($n + $c > 0) {
            self::tarefasDoPedido($pedidoId);
            Auditoria::registrar('financeiro_venda_cancelada', 'pedidos', $pedidoId, ['parcelas_canceladas' => $n, 'comissoes_estornadas' => $c], null);
        }
        return $n + $c;
    }

    private static function exigirAtivo(array $p): void
    {
        if ($p['cancelado_em'] !== null) {
            throw new ErroValidacao('Este pedido foi cancelado junto com a venda: nada novo pode ser lançado.');
        }
    }

    // ------------------------------------------------------------------ tarefas de aviso

    /** Conclui (paga) ou cancela (cancelada) as tarefas de aviso das parcelas que não estão mais abertas. */
    public static function tarefasDoPedido(?int $pedidoId = null): int
    {
        $w = $pedidoId !== null ? ' AND fp.pedido_id = ' . (int) $pedidoId : '';
        $agora = agora_utc();
        $n = Db::q(
            "UPDATE tarefas t JOIN financeiro_parcelas fp ON t.chave_automacao = CONCAT('fin_parc:', fp.id, ':', DATE_FORMAT(fp.vencimento, '%Y%m%d'))
             SET t.concluida_em = IF(fp.status = 'paga', ?, t.concluida_em), t.cancelada_em = IF(fp.status = 'paga', t.cancelada_em, ?)
             WHERE t.automacao = ? AND t.concluida_em IS NULL AND t.cancelada_em IS NULL AND fp.status <> 'aberta'$w",
            [$agora, $agora, self::AUTOMACAO]
        )->rowCount();
        return $n;
    }

    /** Cron (1 vez por hora): vendas canceladas, tarefas de parcela a vencer/atrasada e limpeza das tarefas. */
    public static function cron(): array
    {
        if (AtualizacaoBanco::pendente()) {
            return [];
        }
        $ultima = (string) ConfiguracaoRepository::get('financeiro_cron_em', '');
        if ($ultima !== '' && strtotime($ultima . ' UTC') > time() - 3300) {
            return [];
        }
        ConfiguracaoRepository::set('financeiro_cron_em', agora_utc());
        $canc = 0;
        foreach (Db::todas(
            "SELECT DISTINCT p.id FROM pedidos p
             WHERE p.cancelado_em IS NOT NULL AND (EXISTS (SELECT 1 FROM financeiro_parcelas fp WHERE fp.pedido_id = p.id AND fp.status = 'aberta')
                OR EXISTS (SELECT 1 FROM comissoes c WHERE c.pedido_id = p.id AND c.status = 'pendente' AND c.tipo = 'comissao')) LIMIT 500"
        ) as $l) {
            $canc += self::sincronizarCancelamento((int) $l['id']);
        }
        $hoje = Periodo::hojeLocal();
        $limite = (new DateTimeImmutable($hoje))->modify('+' . self::diasAviso() . ' days')->format('Y-m-d');
        $criadas = 0;
        foreach (Db::todas(
            "SELECT fp.id, fp.tipo, fp.numero, fp.vencimento, fp.valor, fp.recebido, fp.pedido_id, p.numero AS pedido_numero, o.id AS oportunidade_id,
                    IF(uv.perfil = 'comercial', NULL, o.vendedor_id) AS vendedor_id, c.nome
             FROM financeiro_parcelas fp JOIN pedidos p ON p.id = fp.pedido_id JOIN oportunidades o ON o.id = p.oportunidade_id
             JOIN contatos c ON c.id = o.contato_id LEFT JOIN usuarios uv ON uv.id = o.vendedor_id
             WHERE fp.status = 'aberta' AND fp.vencimento <= ? AND p.cancelado_em IS NULL AND o.excluido_em IS NULL
             ORDER BY fp.vencimento LIMIT 2000",
            [$limite]
        ) as $x) {
            $atrasada = $x['vencimento'] < $hoje;
            $qual = $x['tipo'] === 'entrada' ? 'Entrada' : 'Parcela ' . (int) $x['numero'];
            $falta = Dinheiro::br(Dinheiro::doBanco($x['valor']) - Dinheiro::doBanco($x['recebido']));
            $quando = date('d/m/Y', strtotime((string) $x['vencimento']));
            if (TarefaRepository::criarAutomatica([
                'oportunidade_id' => (int) $x['oportunidade_id'],
                'usuario_id' => PosVenda::responsavelTarefa($x['vendedor_id'] !== null ? (int) $x['vendedor_id'] : null),
                'titulo' => mb_substr(($atrasada ? 'Parcela atrasada: ' : 'Parcela vence em ' . $quando . ': ') . $qual . ' de ' . $x['nome'] . ' (' . $falta . ')', 0, 150),
                'descricao' => ($atrasada ? 'Venceu em ' . $quando . ' e ainda não foi registrada como recebida. ' : '')
                    . 'Confira se o cliente pagou e registre o recebimento no pedido (Financeiro). O CRM não cobra nem envia mensagem ao cliente.',
                'tipo' => 'outro', 'vence_em' => $atrasada ? agora_utc() : Automacoes::localParaUtc((string) $x['vencimento'], '09:00'),
                'automacao' => self::AUTOMACAO, 'chave_automacao' => 'fin_parc:' . (int) $x['id'] . ':' . str_replace('-', '', (string) $x['vencimento']),
            ])) {
                $criadas++;
            }
        }
        return ['fin_tarefas' => $criadas, 'fin_tarefas_para_gestor' => self::parcelasDoComercialParaGestor(), 'fin_tarefas_fechadas' => self::tarefasDoPedido(), 'fin_cancelados' => $canc];
    }

    /**
     * O perfil comercial não vê o financeiro: tarefas de parcela abertas que estejam com ele (lead trocado de dono,
     * usuário que virou comercial) passam para um gestor. Sem $usuarioId, corrige todos os comerciais (cron).
     */
    public static function parcelasDoComercialParaGestor(?int $usuarioId = null): int
    {
        $gestor = PosVenda::responsavelTarefa(null);
        if ($gestor === null) {
            return 0;
        }
        $sql = "UPDATE tarefas t JOIN usuarios u ON u.id = t.usuario_id SET t.usuario_id = ?, t.atualizado_em = ?
                WHERE u.perfil = 'comercial' AND t.automacao = ? AND t.concluida_em IS NULL AND t.cancelada_em IS NULL";
        $p = [$gestor, agora_utc(), self::AUTOMACAO];
        if ($usuarioId !== null) {
            $sql .= ' AND t.usuario_id = ?';
            $p[] = $usuarioId;
        }
        return Db::q($sql, $p)->rowCount();
    }

    // ------------------------------------------------------------------ tela Financeiro (lista no escopo)

    /** $filtro: vencer | atrasadas | recebidas. Devolve linhas da lista. */
    public static function lista(string $filtro, string $mes, int $vendedor = 0): array
    {
        [$esc, $p] = Acesso::escopoPedidos('p');
        $w = "($esc) AND o.excluido_em IS NULL";
        if ($vendedor > 0 && Acesso::ehGestor()) {
            $w .= ' AND o.vendedor_id = ?';
            $p[] = $vendedor;
        }
        $hoje = Periodo::hojeLocal();
        $join = 'JOIN pedidos p ON p.id = x.pedido_id JOIN oportunidades o ON o.id = p.oportunidade_id JOIN contatos c ON c.id = o.contato_id LEFT JOIN usuarios u ON u.id = o.vendedor_id';
        if ($filtro === 'recebidas') {
            [$ini, $fim] = [$mes . '-01', (new DateTimeImmutable($mes . '-01'))->modify('first day of next month')->format('Y-m-d')];
            return Db::todas(
                "SELECT x.id, x.pedido_id, x.data_recebimento AS data, x.valor, x.forma, x.estornado_em, p.numero AS pedido_numero, c.nome, u.nome AS vendedor
                 FROM financeiro_recebimentos x $join
                 WHERE $w AND x.data_recebimento >= ? AND x.data_recebimento < ? ORDER BY x.data_recebimento DESC, x.id DESC LIMIT 1000",
                array_merge($p, [$ini, $fim])
            );
        }
        $cond = $filtro === 'atrasadas' ? 'x.vencimento < ?' : 'x.vencimento >= ?';
        return Db::todas(
            "SELECT x.id, x.pedido_id, x.tipo, x.numero, x.vencimento AS data, x.valor, x.recebido, x.forma, p.numero AS pedido_numero, c.nome, u.nome AS vendedor
             FROM financeiro_parcelas x $join
             WHERE $w AND x.status = 'aberta' AND p.cancelado_em IS NULL AND $cond ORDER BY x.vencimento, x.id LIMIT 1000",
            array_merge($p, [$hoje])
        );
    }

    /** Totais dos cartões da tela: atrasado, a vencer em N dias e recebido no mês (centavos), no escopo. */
    public static function totais(string $mes, int $vendedor = 0): array
    {
        [$esc, $p] = Acesso::escopoPedidos('p');
        $w = "($esc) AND o.excluido_em IS NULL";
        if ($vendedor > 0 && Acesso::ehGestor()) {
            $w .= ' AND o.vendedor_id = ?';
            $p[] = $vendedor;
        }
        $hoje = Periodo::hojeLocal();
        $limite = (new DateTimeImmutable($hoje))->modify('+' . self::diasAviso() . ' days')->format('Y-m-d');
        $par = Db::linha(
            "SELECT COALESCE(SUM(IF(x.vencimento < ?, x.valor - x.recebido, 0)), 0) AS atrasado, SUM(x.vencimento < ?) AS n_atrasadas,
                    COALESCE(SUM(IF(x.vencimento >= ? AND x.vencimento <= ?, x.valor - x.recebido, 0)), 0) AS vencer, SUM(x.vencimento >= ? AND x.vencimento <= ?) AS n_vencer
             FROM financeiro_parcelas x JOIN pedidos p ON p.id = x.pedido_id JOIN oportunidades o ON o.id = p.oportunidade_id
             WHERE $w AND x.status = 'aberta' AND p.cancelado_em IS NULL",
            array_merge([$hoje, $hoje, $hoje, $limite, $hoje, $limite], $p)
        );
        $fim = (new DateTimeImmutable($mes . '-01'))->modify('first day of next month')->format('Y-m-d');
        $rec = Db::valor(
            "SELECT COALESCE(SUM(x.valor), 0) FROM financeiro_recebimentos x JOIN pedidos p ON p.id = x.pedido_id JOIN oportunidades o ON o.id = p.oportunidade_id
             WHERE $w AND x.estornado_em IS NULL AND x.data_recebimento >= ? AND x.data_recebimento < ?",
            array_merge($p, [$mes . '-01', $fim])
        );
        return [
            'atrasado' => Dinheiro::doBanco($par['atrasado'] ?? 0), 'n_atrasadas' => (int) ($par['n_atrasadas'] ?? 0),
            'vencer' => Dinheiro::doBanco($par['vencer'] ?? 0), 'n_vencer' => (int) ($par['n_vencer'] ?? 0),
            'recebido_mes' => Dinheiro::doBanco($rec),
        ];
    }
}

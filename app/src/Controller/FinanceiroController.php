<?php
// Lote 3 (v1.3.0): financeiro do pedido (3.1), comissões (3.2) e painel financeiro (3.5).
// Escopo: o pedido vem de PedidoRepository::buscar (vendedor só os pedidos dos leads dele; outro id → 404).
// Plano e recebimento: gestor e o vendedor do pedido. Estorno, marcar comissão paga e investimento/custos: só gestor.
// Perfil comercial (16/12/2026): nenhuma rota daqui (Acesso::exigirFinanceiroPedidos), nem o bloco da ficha do pedido.
// CSRF de todo POST pelo Roteador. Todos os valores são calculados no servidor (Dinheiro, centavos inteiros).
declare(strict_types=1);

final class FinanceiroController
{
    private static function exigirBanco(): void
    {
        if (AtualizacaoBanco::pendente()) {
            if (Requisicao::querJson()) {
                Resposta::json(['ok' => false, 'erro' => 'Atualização em andamento. Tente de novo em alguns minutos.'], 503);
            }
            View::erro(503, 'Atualização em andamento', 'O banco está sendo atualizado para a nova versão. Tente de novo em alguns minutos.');
            exit;
        }
    }

    private static function pedido(int $id): array
    {
        Acesso::exigirFinanceiroPedidos();
        self::exigirBanco();
        $p = PedidoRepository::buscar($id);
        if (!$p) {
            Retorno::erro('Pedido não encontrado.', '/pedidos', 404);
        }
        return $p;
    }

    /** Bloco da ficha do pedido (views/pedidos/_financeiro); null enquanto a migration 016 não foi aplicada. */
    public static function bloco(array $p): ?array
    {
        if (AtualizacaoBanco::pendente()) {
            return null;
        }
        return Financeiro::resumo($p) + ['gestor' => Acesso::ehGestor(), 'diasAviso' => Financeiro::diasAviso()];
    }

    /** POST: plano de pagamento (entrada + parcelas). */
    public static function plano(int $id): void
    {
        $p = self::pedido($id);
        $voltar = "/pedidos/$id#financeiro";
        $entrada = post_texto('entrada', 20);
        $centavos = $entrada === '' ? 0 : Dinheiro::doTexto($entrada);
        if ($centavos === null) {
            Retorno::erro('Valor da entrada inválido.', $voltar, 422, ['exige' => ['entrada']]);
        }
        $qtd = post_texto('qtd', 3);
        if ($qtd !== '' && !ctype_digit($qtd)) {
            Retorno::erro('Quantidade de parcelas inválida.', $voltar, 422, ['exige' => ['qtd']]);
        }
        try {
            $n = Financeiro::gerarPlano($p, [
                'entrada' => $centavos, 'entrada_data' => post_texto('entrada_data', 10), 'entrada_forma' => post_texto('entrada_forma', 10),
                'qtd' => (int) $qtd, 'primeiro' => post_texto('primeiro', 10), 'forma' => post_texto('forma', 10),
            ], (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar, 422, ['exige' => $e->exige]);
        }
        Retorno::ok('Plano de pagamento salvo (' . $n . ' lançamento(s)).', $voltar);
    }

    /** POST: recebimento (data, valor, forma, observação). */
    public static function receber(int $id): void
    {
        $p = self::pedido($id);
        $voltar = "/pedidos/$id#financeiro";
        $valor = Dinheiro::doTexto(post_texto('valor', 20));
        try {
            Financeiro::registrarRecebimento($p, [
                'data' => post_texto('data', 10), 'valor' => $valor ?? 0, 'forma' => post_texto('forma', 10), 'observacao' => post_texto('observacao', 255),
            ], (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar, 422, ['exige' => $e->exige]);
        }
        Retorno::ok('Recebimento registrado.', $voltar);
    }

    /** POST (só gestor): estorno de um recebimento. */
    public static function estornar(int $id): void
    {
        Acesso::exigirGestor();
        $p = self::pedido($id);
        $voltar = "/pedidos/$id#financeiro";
        try {
            Financeiro::estornarRecebimento($p, (int) post_int('recebimento_id'), post_texto('motivo', 255), (int) Auth::id());
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar, 422, ['exige' => $e->exige]);
        }
        Retorno::ok('Recebimento estornado. A comissão dele foi estornada.', $voltar);
    }

    /** GET /financeiro?f=vencer|atrasadas|recebidas&mes=AAAA-MM&vendedor= */
    public static function index(): void
    {
        Acesso::exigirFinanceiroPedidos();
        self::exigirBanco();
        $f = (string) ($_GET['f'] ?? 'vencer');
        if (!in_array($f, ['vencer', 'atrasadas', 'recebidas'], true)) {
            $f = 'vencer';
        }
        $mes = self::mes();
        $vend = Acesso::ehGestor() ? (int) ($_GET['vendedor'] ?? 0) : 0;
        View::render('financeiro/index', [
            'titulo' => 'Financeiro', 'menuAtivo' => 'financeiro', 'filtro' => $f, 'mes' => $mes, 'vendedor' => $vend,
            'linhas' => Financeiro::lista($f, $mes, $vend), 'totais' => Financeiro::totais($mes, $vend), 'diasAviso' => Financeiro::diasAviso(),
            'vendedores' => Acesso::ehGestor() ? Db::todas('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome') : [],
            'hoje' => Periodo::hojeLocal(),
        ]);
    }

    /** GET /comissoes?mes=AAAA-MM&vendedor= */
    public static function comissoes(): void
    {
        Acesso::exigirFinanceiroPedidos();
        self::exigirBanco();
        $mes = self::mes();
        $vend = Acesso::ehGestor() ? (int) ($_GET['vendedor'] ?? 0) : 0;
        View::render('financeiro/comissoes', [
            'titulo' => 'Comissões', 'menuAtivo' => 'comissoes', 'mes' => $mes, 'vendedor' => $vend, 'e' => Comissoes::extrato($mes, $vend),
            'gestor' => Acesso::ehGestor(), 'percentual' => Acesso::ehGestor() ? null : Comissoes::percentual((int) Auth::id()),
            'vendedores' => Acesso::ehGestor() ? Db::todas('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome') : [],
        ]);
    }

    /** POST (só gestor): marca comissões pendentes como pagas. */
    public static function pagar(): void
    {
        Acesso::exigirGestor();
        self::exigirBanco();
        $mes = post_texto('mes', 7);
        $vend = (int) post_int('vendedor');
        $voltar = '/comissoes?mes=' . (Periodo::mesValido($mes) ? $mes : '') . ($vend > 0 ? '&vendedor=' . $vend : '');
        $ids = $_POST['ids'] ?? [];
        $n = Comissoes::marcarPagas(is_array($ids) ? $ids : [], (int) Auth::id());
        if ($n === 0) {
            Retorno::erro('Escolha ao menos uma comissão pendente.', $voltar);
        }
        Retorno::ok($n . ' comissão(ões) marcada(s) como paga(s).', $voltar);
    }

    /** GET /painel/financeiro?ano=AAAA: previsto × recebido por mês; investimento e custos só para o gestor. */
    public static function painel(): void
    {
        Acesso::exigirFinanceiroPedidos();
        self::exigirBanco();
        $ano = (int) ($_GET['ano'] ?? 0);
        $atual = (int) (new DateTimeImmutable('now', fuso_exibicao()))->format('Y');
        if ($ano < 2020 || $ano > $atual + 5) {
            $ano = $atual;
        }
        $fin = Acesso::podeVerFinanceiro();
        View::render('financeiro/painel', [
            'titulo' => 'Painel financeiro', 'menuAtivo' => 'painel_financeiro', 'ano' => $ano, 'anoAtual' => $atual, 'fin' => $fin,
            'd' => PainelFinanceiro::dados($ano, $fin), 'usaChart' => true, 'scriptsExtras' => ['js/financeiro.js'],
        ]);
    }

    private static function mes(): string
    {
        $m = (string) ($_GET['mes'] ?? '');
        return Periodo::mesValido($m) ? $m : (new DateTimeImmutable('now', fuso_exibicao()))->format('Y-m');
    }
}

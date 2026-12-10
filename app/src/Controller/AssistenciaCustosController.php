<?php
// Lote 4 (4.4): POST do custo da assistência (peças, mão de obra, linha). Gestor e vendedor do lead: a assistência
// passa pelo escopo dos pedidos (PedidoRepository::assistencia), como abrir/resolver. CSRF pelo Roteador.
declare(strict_types=1);

final class AssistenciaCustosController
{
    public static function salvar(int $id): void
    {
        if (!EquipesMontagem::disponivel()) {
            Retorno::erro('O banco está sendo atualizado. Tente de novo em alguns minutos.', '/pedidos', 503);
        }
        $a = PedidoRepository::assistencia($id);
        if (!$a) {
            Retorno::erro('Assistência não encontrada.', '/pedidos', 404);
        }
        $voltar = '/pedidos/' . (int) $a['pedido_id'];
        try {
            $total = AssistenciaCustos::salvar($id, $_POST);
        } catch (ErroValidacao $e) {
            Retorno::erro($e->getMessage(), $voltar . '#custos');
        }
        Auditoria::registrar('assistencia_custo', 'assistencias', $id, ['pedido' => (int) $a['pedido_id'], 'total' => Dinheiro::paraBanco($total)]);
        Retorno::ok('Custo da assistência salvo: ' . Dinheiro::br($total) . '.', $voltar . '#custos', ['total' => $total]);
    }
}

<?php
// Regras de negócio de funis e etapas (usadas pelas Configurações).
declare(strict_types=1);

final class FunilService
{
    /** Etapas com que todo funil novo nasce (o gestor pode renomear e acrescentar). */
    private const ETAPAS_PADRAO = [
        ['Novo lead', 'aberta', '#0d6efd', 0, 0],
        ['Venda fechada', 'ganho', '#198754', 100, 0],
        ['Perdido', 'perdido', '#dc3545', 0, 1],
        ['Não qualificado', 'nao_qualificado', '#6c757d', 0, 1],
        ['Venda cancelada', 'cancelado', '#343a40', 0, 0],
    ];

    /** Cria o funil e as etapas básicas numa única transação. */
    public static function criarComEtapasPadrao(string $nome, ?int $tipoProdutoId): int
    {
        return (int) Db::transacao(static function () use ($nome, $tipoProdutoId): int {
            $id = FunilRepository::criar($nome, $tipoProdutoId);
            foreach (self::ETAPAS_PADRAO as [$n, $tipo, $cor, $prob, $motivo]) {
                EtapaRepository::criar($id, [
                    'nome' => $n, 'tipo' => $tipo, 'cor' => $cor, 'probabilidade' => $prob,
                    'exige_valor_orcamento' => 0, 'exige_motivo' => $motivo, 'marca_qualificado' => 0, 'ativa' => 1,
                ]);
            }
            return $id;
        });
    }

    /** Devolve a mensagem de erro se o funil não puder ser desativado, ou null. */
    public static function erroAoDesativarFunil(int $funilId): ?string
    {
        if (FunilRepository::contarOportunidades($funilId) > 0) {
            return 'Este funil tem oportunidades e não pode ser desativado. Mova-as antes.';
        }
        return null;
    }

    /** Valida a mudança de uma etapa existente. Devolve a mensagem de erro ou null. */
    public static function erroAoAlterarEtapa(array $etapa, array $novo): ?string
    {
        $id = (int) $etapa['id'];
        if ($novo['ativa'] === 0 && (int) $etapa['ativa'] === 1 && EtapaRepository::contarOportunidades($id) > 0) {
            return 'A etapa "' . $etapa['nome'] . '" tem oportunidades e não pode ser desativada. Mova-as antes.';
        }
        // Etapa 9 (revisão 02): trocar o tipo de/para "ganho" com oportunidades dentro faria ou desfaria a venda delas sem
        // passar pelo mover (sem a confirmação do pedido na fábrica, cancelando pedidos e compromissos em lote)
        if ($novo['tipo'] !== $etapa['tipo'] && in_array('ganho', [$etapa['tipo'], $novo['tipo']], true) && EtapaRepository::contarOportunidades($id) > 0) {
            return 'A etapa "' . $etapa['nome'] . '" tem oportunidades e não pode mudar de ou para o tipo "Ganho (venda)". Mova-as antes.';
        }
        // O funil precisa manter pelo menos uma etapa aberta ativa (para receber leads novos)
        $deixaDeSerAbertaAtiva = $etapa['tipo'] === 'aberta' && (int) $etapa['ativa'] === 1
            && ($novo['tipo'] !== 'aberta' || $novo['ativa'] === 0);
        if ($deixaDeSerAbertaAtiva && EtapaRepository::contarAbertasAtivas((int) $etapa['funil_id']) <= 1) {
            return 'O funil precisa ter pelo menos uma etapa do tipo "Aberta" ativa.';
        }
        return null;
    }
}

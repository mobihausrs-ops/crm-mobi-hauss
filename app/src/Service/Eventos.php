<?php
// Ganchos de eventos de negócio. A Etapa 6 (API de Conversões) usa aoMudarEtapa para enfileirar eventos.
declare(strict_types=1);

final class Eventos
{
    /**
     * Chamado depois de toda mudança de etapa já gravada.
     * @param array $oportunidade linha atualizada da oportunidade
     * @param array|null $de etapa anterior (null na criação)
     * @param array $para etapa nova
     */
    public static function aoMudarEtapa(array $oportunidade, ?array $de, array $para): void
    {
        // Etapa 3: tarefas automáticas (follow-ups do orçamento, cancelamento ao fechar, recompra)
        try {
            Automacoes::aoAtualizarOportunidade((int) $oportunidade['id']);
        } catch (Throwable $e) {
            // A mudança de etapa já foi gravada; o cron refaz as automações depois
            Log::erro('Falha nas automações ao mudar etapa', ['oportunidade' => (int) $oportunidade['id'], 'msg' => $e->getMessage()]);
        }
        // A Etapa 6 cria aqui os registros em eventos_conversao.
    }

    /** Proposta salva (pode mudar o orçamento enviado e reiniciar os follow-ups). */
    public static function aoSalvarProposta(int $oportunidadeId): void
    {
        try {
            Automacoes::aoAtualizarOportunidade($oportunidadeId);
        } catch (Throwable $e) {
            Log::erro('Falha nas automações ao salvar proposta', ['oportunidade' => $oportunidadeId, 'msg' => $e->getMessage()]);
        }
    }
}

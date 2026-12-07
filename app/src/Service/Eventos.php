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
        // Vazio de propósito: a Etapa 6 cria aqui os registros em eventos_conversao.
    }
}

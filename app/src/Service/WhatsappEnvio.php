<?php
// Envio de mensagens pelo CRM (só respostas) e regra de custo.
declare(strict_types=1);

final class WhatsappEnvio
{
    /**
     * Mensagens de serviço usadas no mês (mês civil no fuso da loja): enviadas pelo CRM (texto e mídia, sem template)
     * ou que a Meta já marcou com pricing type "regular" (cobradas). Cada mensagem conta uma vez.
     */
    public static function usoCotaMes(): int
    {
        $inicio = (new DateTimeImmutable('first day of this month 00:00', fuso_exibicao()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return (int) Db::valor(
            "SELECT COUNT(*) FROM mensagens
             WHERE criado_em >= ? AND direcao = 'saida' AND status <> 'falhou'
               AND ((origem = 'crm' AND tipo <> 'template') OR pricing_tipo = 'regular')",
            [$inicio]
        );
    }
}

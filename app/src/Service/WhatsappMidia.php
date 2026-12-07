<?php
// Mídia do WhatsApp: guardada em app/storage/midia/AAAA/MM (fora da pasta pública), nome aleatório.
declare(strict_types=1);

final class WhatsappMidia
{
    /** Espaço ocupado pelas mídias guardadas (soma do tamanho gravado no banco). */
    public static function espacoUsadoBytes(): int
    {
        return (int) Db::valor("SELECT COALESCE(SUM(midia_tamanho), 0) FROM mensagens WHERE midia_status = 'baixada'");
    }
}

<?php
// Etapa 8: limpeza periódica (chamada pelo app/cron/run.php a cada 5 minutos). Idempotente e em lotes com LIMIT:
// cada execução apaga no máximo um lote por tipo; o que sobrar sai nas execuções seguintes.
//   - webhook_log processado (1 = ok, 2 = esgotou as tentativas) com mais de 30 dias, de qualquer origem;
//   - notificações lidas há mais de 90 dias;
//   - arquivos app-AAAA-MM-DD.log e emails.log de app/storage/logs sem alteração há mais de 30 dias
//     (só esses nomes; php-erros.log e outros nunca são apagados aqui).
declare(strict_types=1);

final class Manutencao
{
    public const DIAS_WEBHOOK = 30;
    public const DIAS_NOTIFICACOES = 90;
    public const DIAS_LOGS = 30;
    public const LOTE = 5000;
    private const PADRAO_LOG = '/^(app-\d{4}-\d{2}-\d{2}\.log|emails\.log)$/';

    /** Roda as três limpezas; cada uma isolada (uma falha não impede as outras). Grava a última execução. */
    public static function executar(): array
    {
        $r = ['webhook_apagados' => 0, 'notificacoes_apagadas' => 0, 'logs_apagados' => 0];
        foreach ([
            'webhook_apagados' => static fn() => self::limparWebhookLog(),
            'notificacoes_apagadas' => static fn() => NotificacaoRepository::limparAntigas(),
            'logs_apagados' => static fn() => self::limparLogs(),
        ] as $k => $fn) {
            try {
                $r[$k] = $fn();
            } catch (Throwable $e) {
                Log::erro('Falha na limpeza (' . $k . ')', ['tipo' => get_class($e), 'msg' => $e->getMessage()]);
            }
        }
        ConfiguracaoRepository::set('manutencao_ultima_execucao', agora_utc());
        if (array_sum($r) > 0) {
            ConfiguracaoRepository::set('manutencao_ultimo_resultado', json_encode($r + ['em' => agora_utc()]));
        }
        return $r;
    }

    /** Minimização (LGPD): payloads de webhook já processados há mais de 30 dias, de todas as origens. */
    public static function limparWebhookLog(): int
    {
        return Db::q('DELETE FROM webhook_log WHERE processado IN (1, 2) AND criado_em < ? ORDER BY id LIMIT ' . self::LOTE,
            [gmdate('Y-m-d H:i:s', time() - self::DIAS_WEBHOOK * 86400)])->rowCount();
    }

    /** Logs antigos: só app-AAAA-MM-DD.log e emails.log, arquivos comuns (não segue link), sem alteração há 30 dias. */
    public static function limparLogs(?int $agora = null): int
    {
        $pasta = STORAGE_DIR . '/logs';
        if (!is_dir($pasta)) {
            return 0;
        }
        $limite = ($agora ?? time()) - self::DIAS_LOGS * 86400;
        $n = 0;
        foreach (scandir($pasta) ?: [] as $nome) {
            if (!preg_match(self::PADRAO_LOG, $nome)) {
                continue;
            }
            $abs = $pasta . '/' . $nome;
            clearstatcache(true, $abs);
            if (is_link($abs) || !is_file($abs) || (int) filemtime($abs) >= $limite) {
                continue;
            }
            if (@unlink($abs)) {
                $n++;
            }
        }
        return $n;
    }
}

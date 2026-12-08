<?php
// Cron principal (Hostinger: a cada 5 minutos). Exemplo no hPanel > Avançado > Cron Jobs:
//   */5 * * * *  /usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/run.php
// Trava contra execução dupla: GET_LOCK no banco + flock em arquivo (WhatsApp e automações).
// A parte da Meta roda depois, já sem essa trava, com travas próprias (Conversoes::cron e MetaSync::cron).
// Tudo o que roda aqui é idempotente: rodar duas vezes seguidas não duplica tarefa, notificação nem e-mail.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}
define('PUBLIC_DIR', dirname(__DIR__, 2) . '/public_html');
require dirname(__DIR__) . '/bootstrap.php';

if (!Config::instalado()) {
    fwrite(STDERR, "CRM não instalado.\n");
    exit(1);
}

$arquivoTrava = STORAGE_DIR . '/cron.lock';
$fp = fopen($arquivoTrava, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    echo "Outra execução do cron está em andamento.\n";
    exit(0);
}
if ((int) Db::valor("SELECT GET_LOCK('crm_cron_run', 0)") !== 1) {
    echo "Outra execução do cron está em andamento (banco).\n";
    exit(0);
}

$inicio = microtime(true);
$r = [];
$falhou = false;
try {
    // Etapa 4: fila do webhook do WhatsApp primeiro (mensagens novas entram antes dos alertas), depois mídia.
    // Cada parte em try/catch: uma falha não impede as automações.
    foreach ([
        'whatsapp' => static fn() => WhatsappWebhook::processarPendentes(),
        'whatsapp_enviando' => static fn() => ['enviando_expiradas' => WhatsappEnvio::expirarEnviando()],
        'midia' => static fn() => WhatsappMidia::cron(),
        'limpeza_whatsapp' => static fn() => [
            'status_apagados' => Db::q('DELETE FROM mensagem_status WHERE criado_em < ? LIMIT 5000', [gmdate('Y-m-d H:i:s', time() - 90 * 86400)])->rowCount()],
        // Etapa 8: limpeza em lotes (webhook_log processado > 30 dias de todas as origens, notificações lidas > 90 dias,
        // app-AAAA-MM-DD.log e emails.log > 30 dias). Grava manutencao_ultima_execucao (Configurações > Saúde do sistema).
        'manutencao' => static fn() => Manutencao::executar(),
        // Etapa 7: minutos de expediente da 1ª resposta dos leads antigos (em lotes) e limpeza do cache vencido dos painéis
        'paineis' => static fn() => ['tempos_resposta' => PainelAtendimento::completarTemposResposta(500),
            'cache_painel_apagado' => Db::q('DELETE FROM painel_cache WHERE expira_em < ? LIMIT 5000', [agora_utc()])->rowCount()],
    ] as $parte => $fn) {
        try {
            $r += $fn();
        } catch (Throwable $e) {
            Log::erro('Falha no cron (' . $parte . ')', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
        }
    }
    $r += Automacoes::executar();
    ConfiguracaoRepository::set('cron_ultima_execucao', agora_utc());
} catch (Throwable $e) {
    Log::erro('Falha no cron', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
    fwrite(STDERR, "Falha no cron. Veja o log.\n");
    $falhou = true;
} finally {
    // Solta a trava do WhatsApp/automações ANTES da Meta: o próximo cron (5 min) roda o WhatsApp mesmo que a Meta demore.
    Db::valor("SELECT RELEASE_LOCK('crm_cron_run')");
    flock($fp, LOCK_UN);
    fclose($fp);
}

// Etapa 6: API de Conversões (Business Messaging) fora da trava do WhatsApp, com trava própria
// (GET_LOCK 'crm_conversoes') e prazo de 60 s: varre as oportunidades alteradas, marca os expirados e envia os
// pendentes em lote. Roda antes da leitura dos anúncios (o prazo de 7 dias dos eventos é o mais apertado).
try {
    $r += Conversoes::cron();
} catch (Throwable $e) {
    Log::erro('Falha no cron (conversoes)', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
}

// Etapa 5: Meta Marketing API fora da trava do cron, com trava própria (GET_LOCK 'crm_meta_sync') e prazo de 120 s.
// Janelas internas: estrutura a cada 6 h; insights às 6h (recuperando dias perdidos) e releitura de ontem e hoje
// às 8h, 11h, 14h, 17h e 20h; um lote da carga inicial por execução.
try {
    $r += MetaSync::cron();
} catch (Throwable $e) {
    Log::erro('Falha no cron (meta_ads)', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
}
$tempo = round(microtime(true) - $inicio, 2);
$resumo = [];
foreach ($r as $k => $v) {
    $resumo[] = "$k=$v";
}
echo 'OK em ' . $tempo . "s: " . implode(', ', $resumo) . PHP_EOL;
if (array_sum($r) > 0) {
    Log::info('Cron executado', $r + ['segundos' => $tempo]);
}
exit($falhou ? 1 : 0);

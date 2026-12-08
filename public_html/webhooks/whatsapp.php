<?php
// Webhook do WhatsApp Cloud API (Meta). Sem login e sem CSRF: protegido pela assinatura X-Hub-Signature-256.
// GET  = verificação (hub.mode, hub.verify_token, hub.challenge).
// POST = grava o corpo bruto em webhook_log, responde 200 rápido e processa em seguida
//        (litespeed_finish_request / fastcgi_finish_request); sem essas funções, o cron processa.
declare(strict_types=1);

define('PUBLIC_DIR', dirname(__DIR__));
require dirname(__DIR__) . '/caminho_app.php';
require APP_BOOT;

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function webhook_responder(int $status, string $corpo): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Length: ' . strlen($corpo));
    echo $corpo;
}

try {
    if (!Config::instalado()) {
        webhook_responder(503, 'Unavailable');
        exit;
    }
    $metodo = Requisicao::metodo();
    if ($metodo === 'GET') {
        [$status, $corpo] = WhatsappWebhook::verificar($_GET);
        webhook_responder($status, $corpo);
        exit;
    }
    if ($metodo !== 'POST') {
        header('Allow: GET, POST');
        webhook_responder(405, 'Method Not Allowed');
        exit;
    }
    // Limite de 3 MB: pelo cabeçalho e pela leitura (não confia só no Content-Length)
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > WhatsappWebhook::LIMITE_BYTES) {
        webhook_responder(413, 'Payload Too Large');
        exit;
    }
    $corpo = (string) file_get_contents('php://input', false, null, 0, WhatsappWebhook::LIMITE_BYTES + 1);
    if (strlen($corpo) > WhatsappWebhook::LIMITE_BYTES) {
        webhook_responder(413, 'Payload Too Large');
        exit;
    }
    if (!WhatsappWebhook::assinaturaValida($corpo, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''))) {
        WhatsappWebhook::registrarRecusa(ip_cliente()); // no máximo 1 linha de log por IP por minuto
        webhook_responder(403, 'Forbidden');
        exit;
    }
    // JSON inválido ou com mais de 64 níveis: recusado já no recebimento (não entra na fila)
    if (!WhatsappWebhook::corpoValido($corpo)) {
        webhook_responder(400, 'Bad Request');
        exit;
    }
    $id = WhatsappWebhook::gravar($corpo);
} catch (Throwable $e) {
    // Sem gravar, a Meta precisa reenviar: responde 500
    Log::erro('Webhook WhatsApp: falha ao receber', ['tipo' => get_class($e), 'msg' => $e->getMessage()]);
    webhook_responder(500, 'Error');
    exit;
}

webhook_responder(200, 'EVENT_RECEIVED');

// Processa logo depois de responder, se o servidor permitir; senão fica para o cron (app/cron/run.php)
$liberou = false;
if (function_exists('litespeed_finish_request')) {
    ignore_user_abort(true);
    litespeed_finish_request();
    $liberou = true;
} elseif (function_exists('fastcgi_finish_request')) {
    ignore_user_abort(true);
    fastcgi_finish_request();
    $liberou = true;
}
if ($liberou) {
    try {
        @set_time_limit(120);
        WhatsappWebhook::processarLog($id);
    } catch (Throwable $e) {
        Log::erro('Webhook WhatsApp: processamento imediato falhou (o cron tenta de novo)', ['log' => $id, 'msg' => $e->getMessage()]);
    }
}

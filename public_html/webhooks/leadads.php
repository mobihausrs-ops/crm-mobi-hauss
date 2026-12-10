<?php
// Lote 3 (v1.3.0), item 3.4: webhook do Lead Ads da Meta (formulário instantâneo). PRONTO E DESLIGADO.
// Desligado (leadads.ativo ausente ou false no app/config.php): responde 404 a tudo, não grava e não registra nada.
// Ligado: GET = verificação (hub.verify_token = leadads.verify_token); POST = assinatura X-Hub-Signature-256 com a
// chave secreta do app (leadads.app_secret ou whatsapp.app_secret), grava em webhook_log, responde 200 e processa em
// seguida (LeadAds); sem litespeed/fastcgi_finish_request, o cron processa. Sem login e sem CSRF (fora do Roteador).
declare(strict_types=1);

define('PUBLIC_DIR', dirname(__DIR__));
require dirname(__DIR__) . '/caminho_app.php';
require APP_BOOT;

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function leadads_responder(int $status, string $corpo): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Length: ' . strlen($corpo));
    echo $corpo;
}

try {
    if (!Config::instalado() || !LeadAds::ativo()) {
        leadads_responder(404, 'Not Found');
        exit;
    }
    if (AtualizacaoBanco::pendente()) {
        leadads_responder(503, 'Unavailable'); // a Meta tenta de novo depois
        exit;
    }
    $metodo = Requisicao::metodo();
    if ($metodo === 'GET') {
        [$status, $corpo] = LeadAds::verificar($_GET);
        leadads_responder($status, $corpo);
        exit;
    }
    if ($metodo !== 'POST') {
        header('Allow: GET, POST');
        leadads_responder(405, 'Method Not Allowed');
        exit;
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > LeadAds::LIMITE_BYTES) {
        leadads_responder(413, 'Payload Too Large');
        exit;
    }
    $corpo = (string) file_get_contents('php://input', false, null, 0, LeadAds::LIMITE_BYTES + 1);
    if (strlen($corpo) > LeadAds::LIMITE_BYTES) {
        leadads_responder(413, 'Payload Too Large');
        exit;
    }
    if (!LeadAds::assinaturaValida($corpo, (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? ''))) {
        leadads_responder(403, 'Forbidden');
        exit;
    }
    if (!is_array(json_decode($corpo, true, 32))) {
        leadads_responder(400, 'Bad Request');
        exit;
    }
    $id = LeadAds::gravar($corpo);
} catch (Throwable $e) {
    Log::erro('Webhook Lead Ads: falha ao receber', ['tipo' => get_class($e)]);
    leadads_responder(500, 'Error');
    exit;
}

leadads_responder(200, 'EVENT_RECEIVED');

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
        @set_time_limit(60);
        LeadAds::processarLog($id);
    } catch (Throwable $e) {
        Log::erro('Webhook Lead Ads: processamento imediato falhou (o cron tenta de novo)', ['log' => $id, 'tipo' => get_class($e)]);
    }
}

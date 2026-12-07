<?php
// Recepção do webhook do WhatsApp: verificação (GET), assinatura X-Hub-Signature-256 sobre o corpo bruto,
// gravação em webhook_log e fila de processamento (com trava, limite de tentativas e sem travar a fila).
declare(strict_types=1);

final class WhatsappWebhook
{
    public const LIMITE_BYTES = 3145728; // 3 MB (limite do payload da Meta)
    public const MAX_TENTATIVAS = 5;
    private const TRAVA_MIN = 5; // processamento parado há mais que isso pode ser retomado

    /** GET de verificação: devolve [status, corpo]. */
    public static function verificar(array $get): array
    {
        $modo = is_string($get['hub_mode'] ?? null) ? $get['hub_mode'] : '';
        $token = is_string($get['hub_verify_token'] ?? null) ? $get['hub_verify_token'] : '';
        $desafio = is_string($get['hub_challenge'] ?? null) ? $get['hub_challenge'] : '';
        $esperado = WhatsappConfig::verifyToken();
        if ($modo === 'subscribe' && $esperado !== '' && hash_equals($esperado, $token) && preg_match('/^[A-Za-z0-9_-]{1,200}$/', $desafio)) {
            return [200, $desafio];
        }
        Log::aviso('Webhook WhatsApp: verificação recusada');
        return [403, 'Forbidden'];
    }

    /** Assinatura "sha256=" + HMAC-SHA256(corpo bruto, app secret), comparada em tempo constante. */
    public static function assinaturaValida(string $corpo, string $cabecalho): bool
    {
        $segredo = WhatsappConfig::appSecret();
        if ($segredo === '' || !str_starts_with($cabecalho, 'sha256=')) {
            return false;
        }
        return hash_equals('sha256=' . hash_hmac('sha256', $corpo, $segredo), $cabecalho);
    }

    /** Grava o corpo bruto na fila. Devolve o ID do registro. */
    public static function gravar(string $corpo): int
    {
        Db::q("INSERT INTO webhook_log (origem, payload_json, processado, criado_em) VALUES ('whatsapp', ?, 0, ?)", [$corpo, agora_utc()]);
        return Db::ultimoId();
    }

    /** Processa um registro da fila se conseguir travá-lo. */
    public static function processarLog(int $id): bool
    {
        $agora = agora_utc();
        $travado = Db::q(
            "UPDATE webhook_log SET processando_desde = ?, tentativas = tentativas + 1
             WHERE id = ? AND origem = 'whatsapp' AND processado = 0 AND (processando_desde IS NULL OR processando_desde < ?)",
            [$agora, $id, gmdate('Y-m-d H:i:s', time() - self::TRAVA_MIN * 60)]
        )->rowCount() === 1;
        if (!$travado) {
            return false;
        }
        $reg = Db::linha('SELECT payload_json, tentativas FROM webhook_log WHERE id = ?', [$id]);
        try {
            $payload = json_decode((string) $reg['payload_json'], true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                throw new RuntimeException('Payload não é um objeto JSON.');
            }
            WhatsappProcessador::processar($payload);
            Db::q('UPDATE webhook_log SET processado = 1, processado_em = ?, processando_desde = NULL, erro = NULL WHERE id = ?', [agora_utc(), $id]);
            return true;
        } catch (Throwable $e) {
            // Erro sem dado pessoal (telefones mascarados); depois do limite de tentativas sai da fila (processado = 2)
            $msg = preg_replace('/\d{8,}/', '***', get_class($e) . ': ' . $e->getMessage()) ?? 'erro';
            $definitivo = (int) $reg['tentativas'] >= self::MAX_TENTATIVAS;
            Db::q(
                'UPDATE webhook_log SET processado = ?, processando_desde = NULL, erro = ?, processado_em = ? WHERE id = ?',
                [$definitivo ? 2 : 0, mb_substr($msg, 0, 1000), $definitivo ? agora_utc() : null, $id]
            );
            Log::erro('Webhook WhatsApp: falha ao processar', ['log' => $id, 'tentativa' => (int) $reg['tentativas'], 'msg' => mb_substr($msg, 0, 300)]);
            return false;
        }
    }

    /** Cron: reprocessa a fila em ordem, sem que um registro com erro trave os seguintes. */
    public static function processarPendentes(int $limite = 300, int $segundos = 120): array
    {
        $inicio = time();
        $ok = 0;
        $falhas = 0;
        $ids = Db::todas(
            "SELECT id FROM webhook_log WHERE origem = 'whatsapp' AND processado = 0 AND (processando_desde IS NULL OR processando_desde < ?)
             ORDER BY id LIMIT " . max(1, min(1000, $limite)),
            [gmdate('Y-m-d H:i:s', time() - self::TRAVA_MIN * 60)]
        );
        foreach ($ids as $l) {
            if (time() - $inicio > $segundos) {
                break;
            }
            self::processarLog((int) $l['id']) ? $ok++ : $falhas++;
        }
        return ['webhook_ok' => $ok, 'webhook_falhas' => $falhas];
    }

    /** Minimização (LGPD): apaga do log os payloads já processados há mais de 30 dias. */
    public static function limparAntigos(): int
    {
        return Db::q("DELETE FROM webhook_log WHERE origem = 'whatsapp' AND processado IN (1, 2) AND criado_em < ? LIMIT 5000",
            [gmdate('Y-m-d H:i:s', time() - 30 * 86400)])->rowCount();
    }
}

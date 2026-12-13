<?php
// Recepção do webhook do WhatsApp: verificação (GET), assinatura X-Hub-Signature-256 sobre o corpo bruto,
// gravação em webhook_log e fila de processamento (com trava, limite de tentativas e sem travar a fila).
declare(strict_types=1);

final class WhatsappWebhook
{
    public const LIMITE_BYTES = 3145728; // 3 MB (limite do payload da Meta)
    public const MAX_TENTATIVAS = 5;
    public const PROFUNDIDADE_JSON = 64;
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
        self::registrarVerificacaoRecusada();
        return [403, 'Forbidden'];
    }

    /**
     * GET de verificação recusado: no máximo 1 linha de log por minuto. As recusas seguintes do mesmo minuto
     * só são contadas, e o total entra numa linha de resumo na primeira recusa de um minuto seguinte
     * (se as recusas param, o resumo do último minuto só aparece na próxima recusa).
     */
    private static function registrarVerificacaoRecusada(): void
    {
        $arq = STORAGE_DIR . '/cache/webhook_verificacao_recusas.json';
        $fp = @fopen($arq, 'c+');
        if (!$fp) {
            return; // sem o contador não grava nada (senão cada GET errado voltaria a gravar uma linha)
        }
        try {
            // Sem esperar: numa enxurrada, quem não pega a trava na hora só deixa de ser contado
            if (!flock($fp, LOCK_EX | LOCK_NB)) {
                return;
            }
            $dados = json_decode((string) stream_get_contents($fp), true);
            $min = gmdate('Y-m-d H:i');
            if (!is_array($dados) || ($dados['min'] ?? '') !== $min) {
                if (is_array($dados) && (int) ($dados['total'] ?? 0) > 1) {
                    Log::aviso('Webhook WhatsApp: resumo de verificações recusadas', ['minuto' => (string) ($dados['min'] ?? ''), 'total' => (int) $dados['total']]);
                }
                $dados = ['min' => $min, 'total' => 0];
                Log::aviso('Webhook WhatsApp: verificação recusada');
            }
            $dados['total'] = (int) $dados['total'] + 1;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($dados));
            fflush($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }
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
            $payload = json_decode((string) $reg['payload_json'], true, self::PROFUNDIDADE_JSON, JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                throw new RuntimeException('Payload não é um objeto JSON.');
            }
            // Cada item é isolado no processador: os que entraram ficam gravados; só os que falharam voltam
            // na próxima tentativa (os gravados são pulados pela idempotência por wamid).
            $r = WhatsappProcessador::processar($payload);
            if ($r['falhas']) {
                $msg = count($r['falhas']) . ' item(ns) com erro: ' . implode(' | ', $r['falhas']);
                return self::registrarFalha($id, (int) $reg['tentativas'], $msg);
            }
            Db::q('UPDATE webhook_log SET processado = 1, processado_em = ?, processando_desde = NULL, erro = NULL WHERE id = ?', [agora_utc(), $id]);
            return true;
        } catch (Throwable $e) {
            // Erro sem dado pessoal (telefones mascarados)
            $msg = preg_replace('/\d{8,}/', '***', get_class($e) . ': ' . $e->getMessage()) ?? 'erro';
            return self::registrarFalha($id, (int) $reg['tentativas'], $msg);
        }
    }

    /** Depois do limite de tentativas o registro sai da fila (processado = 2) e pode ser reprocessado pelo gestor. */
    private static function registrarFalha(int $id, int $tentativas, string $msg): bool
    {
        $definitivo = $tentativas >= self::MAX_TENTATIVAS;
        Db::q(
            'UPDATE webhook_log SET processado = ?, processando_desde = NULL, erro = ?, processado_em = ? WHERE id = ?',
            [$definitivo ? 2 : 0, mb_substr($msg, 0, 1000), $definitivo ? agora_utc() : null, $id]
        );
        Log::erro('Webhook WhatsApp: falha ao processar', ['log' => $id, 'tentativa' => $tentativas, 'msg' => mb_substr($msg, 0, 300)]);
        return false;
    }

    /**
     * Botão "Reprocessar erros" (Configurações > WhatsApp): devolve à fila os registros com erro definitivo
     * (tentativas zeradas). O cron (ou a próxima chamada) processa; o que já entrou não duplica.
     */
    public static function reprocessarErros(): int
    {
        return Db::q(
            "UPDATE webhook_log SET processado = 0, tentativas = 0, processando_desde = NULL, processado_em = NULL, erro = NULL
             WHERE origem = 'whatsapp' AND processado = 2"
        )->rowCount();
    }

    /** JSON válido, objeto e com profundidade de até 64 níveis (o mesmo limite do processamento). */
    public static function corpoValido(string $corpo): bool
    {
        try {
            return is_array(json_decode($corpo, true, self::PROFUNDIDADE_JSON, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return false;
        }
    }

    /**
     * Registro das requisições recusadas (sem assinatura ou assinatura errada) sem encher o log:
     * no máximo 1 linha por IP por minuto, mais 1 linha de resumo por minuto com o total.
     * Contagem num arquivo pequeno em storage/cache, com trava.
     */
    public static function registrarRecusa(string $ip): void
    {
        $arq = STORAGE_DIR . '/cache/webhook_recusas.json';
        $fp = @fopen($arq, 'c+');
        if (!$fp) {
            Log::aviso('Webhook WhatsApp: assinatura inválida ou ausente (sem contador em storage/cache)', ['ip' => $ip]);
            return;
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                return;
            }
            $dados = json_decode((string) stream_get_contents($fp), true);
            $min = gmdate('Y-m-d H:i');
            if (!is_array($dados) || ($dados['min'] ?? '') !== $min) {
                if (is_array($dados) && (int) ($dados['total'] ?? 0) > count((array) ($dados['ips'] ?? []))) {
                    Log::aviso('Webhook WhatsApp: resumo de recusas (assinatura ausente ou inválida)', [
                        'minuto' => (string) ($dados['min'] ?? ''), 'total' => (int) $dados['total'], 'ips' => count((array) ($dados['ips'] ?? [])),
                    ]);
                }
                $dados = ['min' => $min, 'total' => 0, 'ips' => []];
            }
            $dados['total'] = (int) $dados['total'] + 1;
            $chave = substr(hash('sha256', $ip), 0, 16);
            if (!isset($dados['ips'][$chave]) && count($dados['ips']) < 500) {
                $dados['ips'][$chave] = 1;
                Log::aviso('Webhook WhatsApp: assinatura inválida ou ausente', ['ip' => $ip]);
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($dados));
            fflush($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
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

    /**
     * Minimização (LGPD): apaga do log os payloads já processados há mais de 30 dias.
     * Desde a Etapa 8 a regra vale para todas as origens e fica em Manutencao::limparWebhookLog (chamada pelo cron).
     */
    public static function limparAntigos(): int
    {
        return Manutencao::limparWebhookLog();
    }
}

<?php
// Envio de e-mail pelo SMTP da Hostinger (socket próprio, sem Composer) ou mail().
// Modo "log" (só para testes): grava o e-mail em storage/logs/emails.log em vez de enviar.
declare(strict_types=1);

final class Mailer
{
    /** Envia e-mail em texto puro. Devolve true se o servidor aceitou. */
    public static function enviar(string $para, string $assunto, string $texto): bool
    {
        if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $modo = (string) Config::get('email.modo', 'smtp');
        try {
            return match ($modo) {
                'log' => self::gravarEmArquivo($para, $assunto, $texto),
                'mail' => self::viaMail($para, $assunto, $texto),
                default => self::viaSmtp($para, $assunto, $texto),
            };
        } catch (Throwable $e) {
            Log::erro('Falha no envio de e-mail', ['modo' => $modo, 'msg' => $e->getMessage()]);
            return false;
        }
    }

    private static function remetente(): array
    {
        $email = (string) Config::get('email.remetente', '');
        $nome = (string) Config::get('email.remetente_nome', 'CRM Mobi Hauss');
        return [$email, $nome];
    }

    private static function cabecalhoNome(string $nome): string
    {
        return '=?UTF-8?B?' . base64_encode($nome) . '?=';
    }

    private static function montar(string $para, string $assunto, string $texto): string
    {
        [$de, $nome] = self::remetente();
        $dominio = substr(strrchr($de, '@') ?: '@localhost', 1);
        $linhas = [
            'Date: ' . date('r'),
            'From: ' . self::cabecalhoNome($nome) . " <$de>",
            "To: <$para>",
            'Subject: ' . self::cabecalhoNome($assunto),
            'Message-ID: <' . bin2hex(random_bytes(12)) . "@$dominio>",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        return implode("\r\n", $linhas) . "\r\n\r\n" . chunk_split(base64_encode($texto), 76, "\r\n");
    }

    private static function gravarEmArquivo(string $para, string $assunto, string $texto): bool
    {
        $conteudo = "----- " . gmdate('Y-m-d H:i:s') . " UTC\nPara: $para\nAssunto: $assunto\n\n$texto\n";
        return file_put_contents(STORAGE_DIR . '/logs/emails.log', $conteudo, FILE_APPEND | LOCK_EX) !== false;
    }

    private static function viaMail(string $para, string $assunto, string $texto): bool
    {
        [$de, $nome] = self::remetente();
        $cab = 'From: ' . self::cabecalhoNome($nome) . " <$de>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
        return mail($para, self::cabecalhoNome($assunto), chunk_split(base64_encode($texto)), $cab);
    }

    private static function viaSmtp(string $para, string $assunto, string $texto): bool
    {
        $host = (string) Config::get('email.smtp_host', 'smtp.hostinger.com');
        $porta = (int) Config::get('email.smtp_porta', 465);
        $usuario = (string) Config::get('email.smtp_usuario', '');
        $senha = (string) Config::get('email.smtp_senha', '');
        [$de] = self::remetente();
        if ($usuario === '' || $senha === '' || $de === '') {
            Log::aviso('SMTP não configurado em config.php');
            return false;
        }
        // Porta 465: SSL direto. Porta 587: STARTTLS.
        $alvo = ($porta === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $porta;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $s = @stream_socket_client($alvo, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) {
            throw new RuntimeException("Conexão SMTP falhou ($errno)");
        }
        stream_set_timeout($s, 15);
        $ehlo = (string) (parse_url((string) Config::get('app.url', ''), PHP_URL_HOST) ?: 'localhost');
        self::esperar($s, 220);
        self::cmd($s, "EHLO $ehlo", 250);
        if ($porta !== 465) {
            self::cmd($s, 'STARTTLS', 220);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS falhou');
            }
            self::cmd($s, "EHLO $ehlo", 250);
        }
        self::cmd($s, 'AUTH LOGIN', 334);
        self::cmd($s, base64_encode($usuario), 334);
        self::cmd($s, base64_encode($senha), 235);
        self::cmd($s, "MAIL FROM:<$de>", 250);
        self::cmd($s, "RCPT TO:<$para>", [250, 251]);
        self::cmd($s, 'DATA', 354);
        $msg = self::montar($para, $assunto, $texto);
        // Linhas que começam com ponto são duplicadas (regra do SMTP)
        $msg = preg_replace('/^\./m', '..', $msg);
        self::cmd($s, $msg . "\r\n.", 250);
        @fwrite($s, "QUIT\r\n");
        fclose($s);
        return true;
    }

    private static function cmd($s, string $linha, int|array $esperado): void
    {
        fwrite($s, $linha . "\r\n");
        self::esperar($s, $esperado);
    }

    private static function esperar($s, int|array $esperado): void
    {
        $esperado = (array) $esperado;
        $resposta = '';
        while (($l = fgets($s, 515)) !== false) {
            $resposta .= $l;
            if (strlen($l) >= 4 && $l[3] === ' ') {
                break;
            }
        }
        $codigo = (int) substr($resposta, 0, 3);
        if (!in_array($codigo, $esperado, true)) {
            throw new RuntimeException('SMTP respondeu ' . $codigo);
        }
    }
}

<?php
// Log em arquivo (storage/logs). Nunca grave senha, token ou dado pessoal.
declare(strict_types=1);

final class Log
{
    public static function info(string $msg, array $ctx = []): void
    {
        self::gravar('INFO', $msg, $ctx);
    }

    public static function aviso(string $msg, array $ctx = []): void
    {
        self::gravar('AVISO', $msg, $ctx);
    }

    public static function erro(string $msg, array $ctx = []): void
    {
        self::gravar('ERRO', $msg, $ctx);
    }

    private static function gravar(string $nivel, string $msg, array $ctx): void
    {
        $pasta = STORAGE_DIR . '/logs';
        if (!is_dir($pasta)) {
            @mkdir($pasta, 0750, true);
        }
        // Remove quebras de linha para não permitir forjar linhas no log
        $msg = str_replace(["\r", "\n"], ' ', $msg);
        $linha = sprintf(
            "[%s] %s %s%s\n",
            gmdate('Y-m-d H:i:s'),
            $nivel,
            $msg,
            $ctx ? ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
        );
        // Nunca deixa dado pessoal no log: valor de chave duplicada, telefones e e-mails
        $linha = preg_replace("/Duplicate entry '[^']*'/", "Duplicate entry '***'", $linha) ?? $linha;
        $linha = preg_replace('/\+?\b\d{10,13}\b/', '***', $linha) ?? $linha;
        $linha = preg_replace('/[^\s@\'"]+@[^\s@\'"]+\.[a-z]{2,}/i', '***@***', $linha) ?? $linha;
        @file_put_contents($pasta . '/app-' . gmdate('Y-m-d') . '.log', $linha, FILE_APPEND | LOCK_EX);
    }
}

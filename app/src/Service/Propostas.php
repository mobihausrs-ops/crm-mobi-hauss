<?php
// Arquivos PDF das propostas: guardados fora da pasta pública, com nome aleatório, servidos só com login.
declare(strict_types=1);

final class Propostas
{
    public const TAMANHO_MAX = 10 * 1024 * 1024; // 10 MB

    /** Valida o upload (tipo real pelo conteúdo) e grava. Devolve o caminho relativo ou null se não veio arquivo. */
    public static function salvarArquivo(?array $up): ?string
    {
        if (!$up || ($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (!is_array($up) || is_array($up['error']) || $up['error'] !== UPLOAD_ERR_OK) {
            throw new ErroValidacao('Não foi possível receber o arquivo. Tente de novo (máximo de 10 MB).');
        }
        if ($up['size'] <= 0 || $up['size'] > self::TAMANHO_MAX) {
            throw new ErroValidacao('O PDF deve ter no máximo 10 MB.');
        }
        $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($up['tmp_name']);
        $inicio = (string) file_get_contents($up['tmp_name'], false, null, 0, 5);
        if ($tipo !== 'application/pdf' || $inicio !== '%PDF-') {
            throw new ErroValidacao('Envie apenas arquivo PDF.');
        }
        $rel = gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.pdf';
        $destino = STORAGE_DIR . '/propostas/' . $rel;
        if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0750, true) && !is_dir(dirname($destino))) {
            throw new RuntimeException('Não foi possível criar a pasta de propostas');
        }
        if (!move_uploaded_file($up['tmp_name'], $destino)) {
            throw new RuntimeException('Não foi possível gravar o PDF');
        }
        return $rel;
    }

    /** Caminho absoluto seguro a partir do relativo gravado no banco (ou null). */
    public static function caminhoArquivo(string $rel): ?string
    {
        if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.pdf$#', $rel)) {
            return null;
        }
        return STORAGE_DIR . '/propostas/' . $rel;
    }
}

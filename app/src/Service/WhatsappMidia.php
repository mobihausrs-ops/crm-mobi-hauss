<?php
// Mídia do WhatsApp: baixada logo que chega (o ID da Meta vale 7 dias e a URL 5 min) para
// app/storage/midia/AAAA/MM (fora da pasta pública), com nome aleatório, conferindo tamanho e tipo real (finfo).
// Servida só por rota autenticada com o escopo do usuário. Retenção e alerta de espaço pelo cron.
declare(strict_types=1);

final class WhatsappMidia
{
    /** Tipos aceitos (pesquisa: limites da Cloud API) → [categoria, extensão]. */
    public const MIMES = [
        'image/jpeg' => ['image', 'jpg'], 'image/png' => ['image', 'png'], 'image/webp' => ['sticker', 'webp'],
        'audio/aac' => ['audio', 'aac'], 'audio/amr' => ['audio', 'amr'], 'audio/mpeg' => ['audio', 'mp3'],
        'audio/mp4' => ['audio', 'm4a'], 'audio/ogg' => ['audio', 'ogg'],
        'video/mp4' => ['video', 'mp4'], 'video/3gpp' => ['video', '3gp'],
        'application/pdf' => ['document', 'pdf'], 'text/plain' => ['document', 'txt'],
        'application/msword' => ['document', 'doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['document', 'docx'],
        'application/vnd.ms-excel' => ['document', 'xls'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['document', 'xlsx'],
        'application/vnd.ms-powerpoint' => ['document', 'ppt'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['document', 'pptx'],
    ];
    /** Limites por categoria (bytes). */
    public const LIMITES = ['image' => 5242880, 'audio' => 16777216, 'video' => 16777216, 'document' => 104857600, 'sticker' => 512000];
    /** O que o atendente pode anexar pelo CRM (imagem, PDF, áudio e vídeo). */
    public const ENVIO = ['image/jpeg', 'image/png', 'application/pdf', 'audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg', 'video/mp4', 'video/3gpp'];
    private const TENTATIVAS = 6;

    public static function pasta(): string
    {
        return STORAGE_DIR . '/midia';
    }

    /** Caminho absoluto a partir do relativo gravado no banco (recusa qualquer coisa fora do padrão). */
    public static function caminhoAbsoluto(?string $rel): ?string
    {
        if ($rel === null || !preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.[a-z0-9]{2,5}$#', $rel)) {
            return null;
        }
        return self::pasta() . '/' . $rel;
    }

    public static function apagarArquivo(?string $rel): void
    {
        $abs = self::caminhoAbsoluto($rel);
        if ($abs !== null && is_file($abs)) {
            @unlink($abs);
        }
    }

    /** Novo caminho relativo AAAA/MM/aleatorio.ext (cria a pasta). */
    private static function novoCaminho(string $ext): array
    {
        $rel = gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $abs = self::pasta() . '/' . $rel;
        $dir = dirname($abs);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar a pasta de mídia.');
        }
        return [$rel, $abs];
    }

    /**
     * Nome para exibir/baixar com a extensão do tipo REAL do arquivo (nunca a que o cliente mandou):
     * "fatura.exe" detectado como texto vira "fatura.txt".
     */
    public static function nomeComExtensaoReal(?string $nome, string $mime): ?string
    {
        $ext = self::MIMES[$mime][1] ?? null;
        $nome = trim((string) $nome);
        if ($ext === null || $nome === '') {
            return $nome !== '' ? $nome : null;
        }
        $base = preg_replace('/\.[^.]{1,10}$/u', '', $nome) ?? $nome;
        $base = rtrim($base, '. ');
        return mb_substr(($base !== '' ? $base : 'arquivo'), 0, 180) . '.' . $ext;
    }

    /** Tipo real do arquivo (finfo) aceito para a categoria; arquivos Office podem aparecer como zip/ole. */
    public static function mimeReal(string $arquivo, ?string $declarado): ?string
    {
        $real = (string) (new finfo(FILEINFO_MIME_TYPE))->file($arquivo);
        $real = strtolower($real);
        $apelidos = ['audio/x-m4a' => 'audio/mp4', 'audio/mp3' => 'audio/mpeg', 'application/ogg' => 'audio/ogg', 'video/ogg' => 'audio/ogg',
                     'audio/x-wav' => '', 'image/jpg' => 'image/jpeg', 'video/3gp' => 'video/3gpp', 'audio/amr-wb' => 'audio/amr'];
        if (isset($apelidos[$real]) && $apelidos[$real] !== '') {
            $real = $apelidos[$real];
        }
        if (isset(self::MIMES[$real])) {
            return $real;
        }
        $declarado = strtolower(trim(explode(';', (string) $declarado)[0]));
        $office = ['application/zip', 'application/octet-stream', 'application/x-ole-storage', 'application/cdfv2', 'application/vnd.ms-office'];
        if (in_array($real, $office, true) && isset(self::MIMES[$declarado]) && self::MIMES[$declarado][0] === 'document' && !in_array($declarado, ['application/pdf', 'text/plain'], true)) {
            return $declarado;
        }
        // Vídeo mp4 só com áudio às vezes é detectado como audio/mp4 e vice-versa
        if ($real === 'audio/mp4' && $declarado === 'video/mp4') {
            return 'video/mp4';
        }
        return null;
    }

    /**
     * Baixa a mídia de uma mensagem recebida: GET /{media-id} → url → download com o token.
     * Confere tamanho (antes e durante) e tipo real. Falha temporária fica pendente para o cron.
     */
    public static function baixarMensagem(int $mensagemId): bool
    {
        $m = Db::linha("SELECT id, midia_id, midia_mime, midia_nome, midia_status, midia_tentativas, tipo FROM mensagens WHERE id = ?", [$mensagemId]);
        if (!$m || $m['midia_status'] !== 'pendente' || !$m['midia_id']) {
            return false;
        }
        if (!WhatsappConfig::prontoParaEnviar()) {
            return false; // sem token: espera configurar
        }
        Db::q('UPDATE mensagens SET midia_tentativas = midia_tentativas + 1 WHERE id = ?', [$mensagemId]);
        $info = GraphApi::chamar('GET', '/' . rawurlencode((string) $m['midia_id']));
        if (!$info['ok'] || !is_string($info['dados']['url'] ?? null)) {
            return self::falhaDownload($m, 'consulta: ' . ($info['erro']['mensagem'] ?? 'sem URL'));
        }
        $declarado = (string) ($info['dados']['mime_type'] ?? $m['midia_mime'] ?? '');
        $categoria = self::MIMES[strtolower(explode(';', $declarado)[0])][0] ?? ($m['tipo'] === 'sticker' ? 'sticker' : (string) $m['tipo']);
        $limite = self::LIMITES[$categoria] ?? self::LIMITES['document'];
        $tamanho = (int) ($info['dados']['file_size'] ?? 0);
        if ($tamanho > $limite) {
            return self::falhaDefinitiva($mensagemId, 'Arquivo maior que o limite (' . round($tamanho / 1048576, 1) . ' MB).');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'crmmid');
        $d = GraphApi::baixar($info['dados']['url'], $tmp, $limite);
        if (!$d['ok']) {
            @unlink($tmp);
            if (str_contains((string) $d['erro'], 'limite')) {
                return self::falhaDefinitiva($mensagemId, 'Arquivo maior que o limite.');
            }
            if (($d['recusado'] ?? false) === true) {
                // Endereço fora dos hosts da Meta: tentar de novo não muda nada
                return self::falhaDefinitiva($mensagemId, 'Endereço de mídia recusado.');
            }
            return self::falhaDownload($m, 'download: ' . $d['erro']);
        }
        $mime = self::mimeReal($tmp, $declarado);
        if ($mime === null) {
            @unlink($tmp);
            Log::aviso('WhatsApp: mídia recusada pelo tipo real', ['mensagem' => $mensagemId]);
            return self::falhaDefinitiva($mensagemId, 'Tipo de arquivo não aceito.');
        }
        $sha = (string) ($info['dados']['sha256'] ?? '');
        if ($sha !== '' && !hash_equals(strtolower($sha), hash_file('sha256', $tmp)) && !hash_equals($sha, base64_encode(hash_file('sha256', $tmp, true)))) {
            Log::aviso('WhatsApp: sha256 da mídia diferente do informado (formato não confirmado)', ['mensagem' => $mensagemId]);
        }
        [$rel, $abs] = self::novoCaminho(self::MIMES[$mime][1]);
        if (!@rename($tmp, $abs)) {
            if (!@copy($tmp, $abs)) {
                @unlink($tmp);
                return self::falhaDownload($m, 'gravação');
            }
            @unlink($tmp);
        }
        @chmod($abs, 0640);
        Db::q(
            "UPDATE mensagens SET midia_caminho = ?, midia_mime = ?, midia_tamanho = ?, midia_nome = ?, midia_status = 'baixada', atualizado_em = ? WHERE id = ? AND midia_status = 'pendente'",
            [$rel, $mime, (int) filesize($abs), self::nomeComExtensaoReal($m['midia_nome'], $mime), agora_utc(), $mensagemId]
        );
        return true;
    }

    private static function falhaDownload(array $m, string $motivo): bool
    {
        Log::aviso('WhatsApp: falha ao baixar mídia', ['mensagem' => (int) $m['id'], 'motivo' => mb_substr($motivo, 0, 150)]);
        if ((int) $m['midia_tentativas'] + 1 >= self::TENTATIVAS) {
            return self::falhaDefinitiva((int) $m['id'], 'Não foi possível baixar a mídia.');
        }
        return false;
    }

    private static function falhaDefinitiva(int $id, string $motivo): bool
    {
        Db::q("UPDATE mensagens SET midia_status = 'falhou', erro = ?, atualizado_em = ? WHERE id = ?", [mb_substr($motivo, 0, 255), agora_utc(), $id]);
        return false;
    }

    /**
     * Arquivo anexado pelo atendente: confere erro de upload, tamanho e tipo real.
     * Devolve [caminho relativo, caminho absoluto, mime, categoria, tamanho, nome original].
     */
    public static function receberUpload(array $f): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
            $max = ini_get('upload_max_filesize');
            throw new ErroValidacao(($f['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE
                ? "Arquivo maior que o limite do servidor ($max)." : 'Não foi possível receber o arquivo.');
        }
        $mime = self::mimeReal((string) $f['tmp_name'], (string) ($f['type'] ?? ''));
        if ($mime === null || !in_array($mime, self::ENVIO, true)) {
            throw new ErroValidacao('Tipo de arquivo não aceito. Envie imagem (JPG ou PNG), PDF, áudio ou vídeo MP4.');
        }
        $cat = self::MIMES[$mime][0];
        $tam = (int) filesize((string) $f['tmp_name']);
        if ($tam <= 0 || $tam > self::LIMITES[$cat]) {
            throw new ErroValidacao('Arquivo maior que o limite do WhatsApp para ' . ['image' => 'imagem (5 MB)', 'audio' => 'áudio (16 MB)', 'video' => 'vídeo (16 MB)', 'document' => 'documento (100 MB)'][$cat] . '.');
        }
        [$rel, $abs] = self::novoCaminho(self::MIMES[$mime][1]);
        if (!move_uploaded_file((string) $f['tmp_name'], $abs)) {
            throw new ErroValidacao('Não foi possível guardar o arquivo.');
        }
        @chmod($abs, 0640);
        $nome = preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', basename((string) ($f['name'] ?? 'arquivo'))) ?? 'arquivo';
        $nome = self::nomeComExtensaoReal(mb_substr($nome, 0, 120), $mime) ?? ('arquivo.' . self::MIMES[$mime][1]);
        return [$rel, $abs, $mime, $cat, $tam, $nome];
    }

    /** Envia o arquivo à Meta (POST /{phone-number-id}/media) e devolve o media id. */
    public static function subir(string $abs, string $mime, string $nome): array
    {
        return GraphApi::chamar('POST', '/' . WhatsappConfig::phoneNumberId() . '/media', [], null, [
            'messaging_product' => 'whatsapp',
            'type' => $mime,
            'file' => new CURLFile($abs, $mime, $nome),
        ]);
    }

    /** Entrega o arquivo ao navegador (a rota já conferiu login e escopo). Aceita Range para áudio e vídeo. */
    public static function servir(array $m, bool $baixar): never
    {
        $abs = self::caminhoAbsoluto($m['midia_caminho']);
        $mime = (string) $m['midia_mime'];
        if ($abs === null || !is_file($abs) || !isset(self::MIMES[$mime])) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Arquivo não disponível.');
        }
        $tam = (int) filesize($abs);
        $inline = !$baixar && in_array(self::MIMES[$mime][0], ['image', 'audio', 'video', 'sticker'], true);
        $nome = self::nomeComExtensaoReal($m['midia_nome'], $mime) ?? ('arquivo.' . self::MIMES[$mime][1]);
        $nomeAscii = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $nome) ?: 'arquivo';
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: private, max-age=3600');
        header('Referrer-Policy: same-origin');
        header('Accept-Ranges: bytes');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nomeAscii . '"; filename*=UTF-8\'\'' . rawurlencode((string) $nome));
        $ini = 0;
        $fim = $tam - 1;
        $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
        if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $r) && ($r[1] !== '' || $r[2] !== '')) {
            if ($r[1] === '') {
                $ini = max(0, $tam - (int) $r[2]);
            } else {
                $ini = (int) $r[1];
                $fim = $r[2] !== '' ? min((int) $r[2], $tam - 1) : $tam - 1;
            }
            if ($ini > $fim || $ini >= $tam) {
                http_response_code(416);
                header('Content-Range: bytes */' . $tam);
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $ini-$fim/$tam");
        }
        header('Content-Length: ' . ($fim - $ini + 1));
        if (Requisicao::metodo() === 'HEAD') {
            exit;
        }
        $fp = fopen($abs, 'rb');
        fseek($fp, $ini);
        $resta = $fim - $ini + 1;
        while ($resta > 0 && !feof($fp)) {
            $parte = fread($fp, (int) min(65536, $resta));
            if ($parte === false) {
                break;
            }
            $resta -= strlen($parte);
            echo $parte;
        }
        fclose($fp);
        exit;
    }

    /** Espaço ocupado pelas mídias guardadas (soma do tamanho gravado no banco). */
    public static function espacoUsadoBytes(): int
    {
        return (int) Db::valor("SELECT COALESCE(SUM(midia_tamanho), 0) FROM mensagens WHERE midia_status = 'baixada'");
    }

    /**
     * Cron: tenta de novo os downloads pendentes, marca como expirados os de mais de 7 dias (o ID da Meta não vale mais),
     * aplica a retenção (mídias de oportunidades perdidas/não qualificadas há mais de N dias) e avisa sobre o espaço.
     */
    public static function cron(): array
    {
        $r = ['baixadas' => 0, 'expiradas' => 0, 'apagadas' => 0];
        $limite7 = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $r['expiradas'] = Db::q("UPDATE mensagens SET midia_status = 'expirada', atualizado_em = ? WHERE midia_status = 'pendente' AND criado_em < ?", [agora_utc(), $limite7])->rowCount();
        if (WhatsappConfig::prontoParaEnviar()) {
            foreach (Db::todas("SELECT id FROM mensagens WHERE midia_status = 'pendente' ORDER BY id LIMIT 30") as $m) {
                $r['baixadas'] += self::baixarMensagem((int) $m['id']) ? 1 : 0;
            }
        }
        $dias = WhatsappConfig::retencaoMidiaDias();
        if ($dias > 0) {
            $corte = gmdate('Y-m-d H:i:s', time() - $dias * 86400);
            $lista = Db::todas(
                "SELECT m.id, m.midia_caminho FROM mensagens m
                 JOIN conversas cv ON cv.id = m.conversa_id
                 JOIN oportunidades o ON o.id = cv.oportunidade_id
                 JOIN etapas e ON e.id = o.etapa_id
                 WHERE m.midia_status = 'baixada' AND e.tipo IN ('perdido','nao_qualificado') AND o.etapa_alterada_em < ?
                 LIMIT 500",
                [$corte]
            );
            foreach ($lista as $m) {
                self::apagarArquivo($m['midia_caminho']);
                Db::q("UPDATE mensagens SET midia_status = 'apagada', midia_caminho = NULL, atualizado_em = ? WHERE id = ?", [agora_utc(), (int) $m['id']]);
                $r['apagadas']++;
            }
        }
        $alerta = WhatsappConfig::alertaEspacoMb();
        if ($alerta > 0) {
            $usado = self::espacoUsadoBytes() / 1048576;
            if ($usado >= $alerta) {
                foreach (Automacoes::gestores() as $g) {
                    NotificacaoRepository::criar((int) $g['id'], 'espaco_midia',
                        'As mídias do WhatsApp ocupam ' . number_format($usado, 0, ',', '.') . ' MB (alerta em ' . $alerta . ' MB). Revise a retenção em Configurações > WhatsApp.',
                        '/configuracoes?aba=whatsapp', 'espaco_midia:' . gmdate('Y-m-d') . ':' . $g['id']);
                }
            }
        }
        return $r;
    }
}

<?php
// Lote 4 (4.1 e 4.3): fotos da medição e da montagem e a assinatura do cliente. Guardadas fora da pasta pública
// (storage/obras/...), com nome aleatório, e servidas só com login (cada controller confere o acesso antes).
// Tipo conferido pelo conteúdo (finfo + getimagesize): JPEG, PNG ou WebP até 12 MB. Com a extensão GD (padrão na
// hospedagem), a foto é regravada em JPEG (até 2000 px no lado maior, já girada pela orientação do celular): isso
// tira os dados EXIF (local GPS, aparelho). Sem GD, o arquivo é guardado como chegou (com EXIF) e o log avisa.
declare(strict_types=1);

final class FotosObra
{
    public const TAMANHO_MAX = 12 * 1024 * 1024;
    public const LADO_MAX = 2000;
    public const ASSINATURA_MAX = 400 * 1024;
    private const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** $_FILES['fotos'] (múltiplo) → lista de uploads, ignorando campos vazios. */
    public static function normalizar(array $f): array
    {
        if (!isset($f['error'])) {
            return [];
        }
        if (!is_array($f['error'])) {
            return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
        }
        $r = [];
        foreach (array_keys($f['error']) as $i) {
            if (is_array($f['error'][$i]) || $f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $r[] = ['tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i], 'size' => (int) ($f['size'][$i] ?? 0)];
        }
        return $r;
    }

    /** Valida e grava uma foto em storage/obras/$pasta/AAAA/MM. Devolve [caminho relativo, bytes gravados]. */
    public static function gravar(array $up, string $pasta): array
    {
        if (!in_array($pasta, ['medicao', 'montagem'], true)) {
            throw new InvalidArgumentException('Pasta inválida');
        }
        if (in_array($up['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ErroValidacao('A foto passou do limite de tamanho deste servidor.');
        }
        if (($up['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $up['tmp_name'])) {
            throw new ErroValidacao('Não foi possível receber a foto. Tente de novo.');
        }
        if ($up['size'] <= 0 || $up['size'] > self::TAMANHO_MAX) {
            throw new ErroValidacao('Cada foto deve ter no máximo ' . (self::TAMANHO_MAX / 1048576) . ' MB.');
        }
        $tmp = (string) $up['tmp_name'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $info = @getimagesize($tmp);
        if (!isset(self::TIPOS[$mime]) || !$info || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 50000000) {
            throw new ErroValidacao('Envie apenas fotos JPG, PNG ou WebP.');
        }
        $rel = $pasta . '/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16));
        $destino = STORAGE_DIR . '/obras/' . $rel;
        if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0750, true) && !is_dir(dirname($destino))) {
            throw new RuntimeException('Não foi possível criar a pasta das fotos');
        }
        $jpeg = self::regravar($tmp, $mime);
        if ($jpeg !== null) {
            $rel .= '.jpg';
            if (file_put_contents($destino . '.jpg', $jpeg) === false) {
                throw new RuntimeException('Não foi possível gravar a foto');
            }
            return [$rel, strlen($jpeg)];
        }
        Log::aviso('Foto guardada sem tirar o EXIF (extensão GD indisponível)', ['pasta' => $pasta]);
        $rel .= '.' . self::TIPOS[$mime];
        if (!move_uploaded_file($tmp, STORAGE_DIR . '/obras/' . $rel)) {
            throw new RuntimeException('Não foi possível gravar a foto');
        }
        return [$rel, (int) $up['size']];
    }

    /**
     * Assinatura desenhada na tela (data:image/png;base64,...). Confere que é PNG de verdade, o tamanho, as medidas e
     * que não está em branco (precisa de traço). Devolve o caminho relativo gravado (PNG regravado, sem metadados).
     */
    public static function gravarAssinatura(string $dataUrl): string
    {
        $pref = 'data:image/png;base64,';
        if (!str_starts_with($dataUrl, $pref)) {
            throw new ErroValidacao('Peça ao cliente para assinar no quadro.');
        }
        $b64 = substr($dataUrl, strlen($pref));
        if (strlen($b64) > (int) ceil(self::ASSINATURA_MAX * 4 / 3) + 4) {
            throw new ErroValidacao('A assinatura ficou grande demais. Limpe e assine de novo.');
        }
        $bin = base64_decode($b64, true);
        if ($bin === false || strlen($bin) < 100 || strlen($bin) > self::ASSINATURA_MAX || !str_starts_with($bin, "\x89PNG\r\n\x1a\n")) {
            throw new ErroValidacao('Assinatura inválida. Limpe e assine de novo.');
        }
        $info = @getimagesizefromstring($bin);
        if (!$info || ($info['mime'] ?? '') !== 'image/png' || $info[0] < 100 || $info[1] < 50 || $info[0] > 3000 || $info[1] > 2000) {
            throw new ErroValidacao('Assinatura inválida. Limpe e assine de novo.');
        }
        $png = $bin;
        if (function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($bin);
            if (!$im) {
                throw new ErroValidacao('Assinatura inválida. Limpe e assine de novo.');
            }
            [$tinta, $amostras] = self::tinta($im);
            if ($tinta < 40 || $tinta > $amostras * 0.6) {
                imagedestroy($im);
                throw new ErroValidacao($tinta < 40 ? 'A assinatura está em branco. Peça ao cliente para assinar no quadro.' : 'Assinatura inválida. Limpe e assine de novo.');
            }
            imagesavealpha($im, true);
            ob_start();
            imagepng($im, null, 6);
            $png = (string) ob_get_clean();
            imagedestroy($im);
        }
        $rel = 'assinatura/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.png';
        $destino = STORAGE_DIR . '/obras/' . $rel;
        if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0750, true) && !is_dir(dirname($destino))) {
            throw new RuntimeException('Não foi possível criar a pasta das assinaturas');
        }
        if (file_put_contents($destino, $png) === false) {
            throw new RuntimeException('Não foi possível gravar a assinatura');
        }
        return $rel;
    }

    /** Assinatura como data: URI (o CSP permite img data:), ou null. */
    public static function dataUri(?string $rel): ?string
    {
        $c = self::caminho((string) $rel);
        if (!$c || !is_file($c) || filesize($c) > self::ASSINATURA_MAX * 2) {
            return null;
        }
        return 'data:image/png;base64,' . base64_encode((string) file_get_contents($c));
    }

    /** Envia a foto ao navegador (cabeçalhos seguros). */
    public static function enviar(string $rel): void
    {
        $c = self::caminho($rel);
        if (!$c || !is_file($c)) {
            View::erro(404, 'Foto não encontrada', 'A foto não está mais disponível.');
            return;
        }
        $ext = pathinfo($c, PATHINFO_EXTENSION);
        header('Content-Type: ' . (array_search($ext, self::TIPOS, true) ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($c));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, max-age=600');
        header('X-Robots-Tag: noindex, nofollow');
        readfile($c);
    }

    public static function apagar(string $rel): void
    {
        $c = self::caminho($rel);
        if ($c && is_file($c)) {
            @unlink($c);
        }
    }

    /** Corpo do POST maior que o limite do PHP: $_POST e $_FILES chegam vazios. */
    public static function corpoGrandeDemais(): bool
    {
        return !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    private static function caminho(string $rel): ?string
    {
        if (!preg_match('#^(medicao|montagem|assinatura)/\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp)$#', $rel)) {
            return null;
        }
        return STORAGE_DIR . '/obras/' . $rel;
    }

    /** Regrava em JPEG com GD (gira pela orientação EXIF e reduz). null se GD não estiver disponível. */
    private static function regravar(string $arquivo, string $mime): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }
        @ini_set('memory_limit', '512M');
        $im = @imagecreatefromstring((string) file_get_contents($arquivo));
        if (!$im) {
            throw new ErroValidacao('Não foi possível ler a foto. Envie JPG, PNG ou WebP.');
        }
        $giro = 0;
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($arquivo);
            $giro = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $esc = min(1, self::LADO_MAX / max($w, $h));
        $nw = max(1, (int) round($w * $esc));
        $nh = max(1, (int) round($h * $esc));
        $novo = imagecreatetruecolor($nw, $nh);
        imagefill($novo, 0, 0, imagecolorallocate($novo, 255, 255, 255)); // PNG transparente fica com fundo branco
        imagecopyresampled($novo, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($im);
        // Gira depois de reduzir: girar a foto inteira (até 50 MP) dobrava a memória usada pelo GD
        if ($giro !== 0 && ($r = imagerotate($novo, $giro, 0))) {
            imagedestroy($novo);
            $novo = $r;
        }
        ob_start();
        imagejpeg($novo, null, 82);
        $jpeg = (string) ob_get_clean();
        imagedestroy($novo);
        return $jpeg;
    }

    /** [pontos com traço visível (opaco e escuro), total de pontos] numa amostra a cada 2 px. */
    private static function tinta(GdImage $im): array
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $n = 0;
        $total = 0;
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                $total++;
                $c = imagecolorsforindex($im, imagecolorat($im, $x, $y));
                if ($c['alpha'] < 64 && ($c['red'] + $c['green'] + $c['blue']) < 384) {
                    $n++;
                }
            }
        }
        return [$n, $total];
    }
}

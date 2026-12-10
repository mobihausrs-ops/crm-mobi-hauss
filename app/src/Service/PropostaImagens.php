<?php
// Lote 2 (v1.2.0), item 2.1: imagens da proposta (renders do Promob, fotos). Guardadas fora da pasta pública
// (storage/propostas/img), com nome aleatório; servidas só com login (escopo do lead) ou pelo link válido do cliente.
// Tipo conferido pelo conteúdo (finfo + getimagesize): só JPEG, PNG e WebP, até 8 MB, até 12 por proposta.
// Também guarda o logotipo da loja (Configurações > Padrões de venda), que aparece embutido no documento.
declare(strict_types=1);

final class PropostaImagens
{
    public const TAMANHO_MAX = 8 * 1024 * 1024;
    public const MAX_POR_PROPOSTA = 12;
    public const LOGO_MAX = 1024 * 1024;
    private const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const CHAVE_LOGO = 'proposta_logo';

    public static function daProposta(int $propostaId): array
    {
        return Db::todas('SELECT id, proposta_id, arquivo, tipo, legenda, tamanho FROM proposta_imagens WHERE proposta_id = ? ORDER BY id', [$propostaId]);
    }

    public static function buscar(int $id, int $propostaId): ?array
    {
        return Db::linha('SELECT * FROM proposta_imagens WHERE id = ? AND proposta_id = ?', [$id, $propostaId]);
    }

    /** Recebe vários arquivos (input name="imagens[]"). Devolve quantas gravou. */
    public static function receber(int $propostaId, array $files, ?string $legenda, int $usuarioId): int
    {
        $lista = self::normalizar($files);
        if (!$lista) {
            throw new ErroValidacao('Escolha pelo menos uma imagem.');
        }
        $ja = (int) Db::valor('SELECT COUNT(*) FROM proposta_imagens WHERE proposta_id = ?', [$propostaId]);
        if ($ja + count($lista) > self::MAX_POR_PROPOSTA) {
            throw new ErroValidacao('Cada proposta pode ter até ' . self::MAX_POR_PROPOSTA . ' imagens (já tem ' . $ja . ').');
        }
        $gravados = [];
        try {
            foreach ($lista as $up) {
                [$rel, $tipo] = self::gravar($up, self::TAMANHO_MAX, 'img/' . gmdate('Y/m'));
                $gravados[] = $rel;
                Db::q(
                    'INSERT INTO proposta_imagens (proposta_id, arquivo, tipo, legenda, tamanho, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$propostaId, $rel, $tipo, $legenda, (int) $up['size'], $usuarioId, agora_utc()]
                );
            }
        } catch (Throwable $e) {
            foreach ($gravados as $rel) {
                self::apagarArquivo($rel); // sem arquivo órfão; as linhas já gravadas apontam para arquivos válidos
            }
            Db::q('DELETE FROM proposta_imagens WHERE proposta_id = ? AND arquivo IN (' . implode(',', array_fill(0, max(1, count($gravados)), '?')) . ')', array_merge([$propostaId], $gravados ?: ['-']));
            throw $e;
        }
        return count($gravados);
    }

    /** Nova versão: copia (arquivo novo) as imagens da versão anterior mais recente que tem imagens. Devolve quantas. */
    public static function copiarDaAnterior(int $oportunidadeId, int $novaId, int $usuarioId): int
    {
        $origem = Db::valor(
            'SELECT p.id FROM propostas p WHERE p.oportunidade_id = ? AND p.id <> ? AND EXISTS (SELECT 1 FROM proposta_imagens i WHERE i.proposta_id = p.id)
             ORDER BY p.versao DESC LIMIT 1',
            [$oportunidadeId, $novaId]
        );
        $n = 0;
        foreach ($origem !== null ? self::daProposta((int) $origem) : [] as $img) {
            $de = self::caminho((string) $img['arquivo']);
            if (!$de || !is_file($de) || $n >= self::MAX_POR_PROPOSTA) {
                continue;
            }
            $rel = 'img/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . pathinfo($de, PATHINFO_EXTENSION);
            $para = STORAGE_DIR . '/propostas/' . $rel;
            if ((!is_dir(dirname($para)) && !mkdir(dirname($para), 0750, true) && !is_dir(dirname($para))) || !copy($de, $para)) {
                continue;
            }
            Db::q(
                'INSERT INTO proposta_imagens (proposta_id, arquivo, tipo, legenda, tamanho, criado_por, criado_em) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$novaId, $rel, $img['tipo'], $img['legenda'], (int) $img['tamanho'], $usuarioId, agora_utc()]
            );
            $n++;
        }
        return $n;
    }

    public static function apagar(array $img): void
    {
        Db::q('DELETE FROM proposta_imagens WHERE id = ?', [(int) $img['id']]);
        self::apagarArquivo((string) $img['arquivo']);
    }

    /** Envia a imagem ao navegador (cabeçalhos seguros). */
    public static function enviar(array $img): void
    {
        $c = self::caminho((string) $img['arquivo']);
        if (!$c || !is_file($c)) {
            View::erro(404, 'Imagem não encontrada', 'A imagem não está mais disponível.');
            return;
        }
        header('Content-Type: ' . (array_search(pathinfo($c, PATHINFO_EXTENSION), self::TIPOS, true) ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($c));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, max-age=600');
        header('X-Robots-Tag: noindex, nofollow');
        readfile($c);
    }

    // ---------------- logotipo da loja

    public static function salvarLogo(?array $up): bool
    {
        if (!$up || ($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return false;
        }
        [$rel] = self::gravar($up, self::LOGO_MAX, 'marca');
        $antigo = (string) ConfiguracaoRepository::get(self::CHAVE_LOGO, '');
        ConfiguracaoRepository::set(self::CHAVE_LOGO, $rel);
        if ($antigo !== '' && $antigo !== $rel) {
            self::apagarArquivo($antigo);
        }
        return true;
    }

    public static function removerLogo(): void
    {
        $antigo = (string) ConfiguracaoRepository::get(self::CHAVE_LOGO, '');
        ConfiguracaoRepository::set(self::CHAVE_LOGO, '');
        if ($antigo !== '') {
            self::apagarArquivo($antigo);
        }
    }

    /** Logotipo como data: URI (o CSP permite img data:), ou null. */
    public static function logoDataUri(): ?string
    {
        $c = self::caminho((string) ConfiguracaoRepository::get(self::CHAVE_LOGO, ''));
        if (!$c || !is_file($c) || filesize($c) > self::LOGO_MAX) {
            return null;
        }
        $mime = array_search(pathinfo($c, PATHINFO_EXTENSION), self::TIPOS, true);
        return $mime ? 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($c)) : null;
    }

    // ---------------- apoio

    /** Valida e grava um upload. Devolve [caminho relativo, mime]. */
    private static function gravar(array $up, int $max, string $pasta): array
    {
        if (in_array($up['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new ErroValidacao('A imagem passou do limite de tamanho deste servidor.');
        }
        if (($up['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $up['tmp_name'])) {
            throw new ErroValidacao('Não foi possível receber a imagem. Tente de novo.');
        }
        if ($up['size'] <= 0 || $up['size'] > $max) {
            throw new ErroValidacao('Cada imagem deve ter no máximo ' . round($max / 1048576) . ' MB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($up['tmp_name']);
        $info = @getimagesize($up['tmp_name']);
        if (!isset(self::TIPOS[$mime]) || !$info || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 60000000) {
            throw new ErroValidacao('Envie apenas imagens JPG, PNG ou WebP.');
        }
        $rel = $pasta . '/' . bin2hex(random_bytes(16)) . '.' . self::TIPOS[$mime];
        $destino = STORAGE_DIR . '/propostas/' . $rel;
        if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0750, true) && !is_dir(dirname($destino))) {
            throw new RuntimeException('Não foi possível criar a pasta das imagens');
        }
        if (!move_uploaded_file($up['tmp_name'], $destino)) {
            throw new RuntimeException('Não foi possível gravar a imagem');
        }
        return [$rel, $mime];
    }

    /** $_FILES['imagens'] (múltiplo) → lista de uploads, ignorando campos vazios. */
    private static function normalizar(array $f): array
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
            $r[] = ['name' => $f['name'][$i] ?? '', 'type' => '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i], 'size' => (int) ($f['size'][$i] ?? 0)];
        }
        return $r;
    }

    private static function caminho(string $rel): ?string
    {
        if (!preg_match('#^(img/\d{4}/\d{2}|marca)/[a-f0-9]{32}\.(jpg|png|webp)$#', $rel)) {
            return null;
        }
        return STORAGE_DIR . '/propostas/' . $rel;
    }

    private static function apagarArquivo(string $rel): void
    {
        $c = self::caminho($rel);
        if ($c && is_file($c)) {
            @unlink($c);
        }
    }
}

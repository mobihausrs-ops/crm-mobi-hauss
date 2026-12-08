<?php
// Funções curtas usadas em todo o sistema.
declare(strict_types=1);

/** Escapa texto para HTML. Use em TODA saída. */
function h(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Monta URL absoluta do sistema a partir de um caminho (ex.: url('/leads')). */
function url(string $caminho = '/'): string
{
    $base = rtrim((string) Config::get('app.url', ''), '/');
    return $base . '/' . ltrim($caminho, '/');
}

/** Caminho de arquivo em public_html/assets com versão para cache. */
function asset(string $caminho): string
{
    $arquivo = PUBLIC_DIR . '/assets/' . ltrim($caminho, '/');
    $versao = is_file($arquivo) ? (string) filemtime($arquivo) : '1';
    return url('/assets/' . ltrim($caminho, '/')) . '?v=' . $versao;
}

/** Agora em UTC no formato do banco. */
function agora_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Fuso de exibição (configurável). */
function fuso_exibicao(): DateTimeZone
{
    static $fuso = null;
    if ($fuso === null) {
        $nome = 'America/Sao_Paulo';
        try {
            $nome = (string) (ConfiguracaoRepository::get('fuso_horario') ?: $nome);
            $fuso = new DateTimeZone($nome);
        } catch (Throwable) {
            $fuso = new DateTimeZone('America/Sao_Paulo');
        }
    }
    return $fuso;
}

/** Converte data/hora UTC do banco para texto no fuso de exibição. */
function data_br(?string $utc, string $formato = 'd/m/Y H:i'): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    try {
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(fuso_exibicao())->format($formato);
    } catch (Throwable) {
        return '';
    }
}

/** Formata valor em reais. */
function moeda(float|string|null $valor): string
{
    if ($valor === null || $valor === '') {
        return '—';
    }
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

/** Redireciona e encerra. Só aceita caminhos internos. */
function redirecionar(string $caminho): never
{
    if (!str_starts_with($caminho, '/') || str_starts_with($caminho, '//')) {
        $caminho = '/';
    }
    header('Location: ' . url($caminho), true, 303);
    exit;
}

/** IP do visitante (usado só como hash ou na auditoria). */
function ip_cliente(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** Requisição está em HTTPS? */
function em_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/** Cookies devem sair com Secure? (HTTPS agora ou URL do sistema em https) */
function cookie_seguro(): bool
{
    return em_https() || str_starts_with((string) Config::get('app.url', ''), 'https://');
}

/** Lê campo de texto do POST, sem espaços nas pontas e com tamanho máximo. */
function post_texto(string $campo, int $max = 255): string
{
    $v = $_POST[$campo] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim($v);
    return mb_substr($v, 0, $max);
}

/** Lê inteiro do POST (null se ausente ou inválido). */
function post_int(string $campo): ?int
{
    $v = $_POST[$campo] ?? null;
    if (!is_string($v) || !preg_match('/^-?\d{1,10}$/', trim($v))) {
        return null;
    }
    return (int) $v;
}

/** Checkbox marcado? */
function post_bool(string $campo): int
{
    return isset($_POST[$campo]) && $_POST[$campo] !== '0' ? 1 : 0;
}

/** Endereço base das bibliotecas (CDN). Pode ser trocado em config.php (app.cdn). */
function cdn_base(): string
{
    $cdn = (string) Config::get('app.cdn', '');
    if ($cdn === '') {
        $cdn = (string) (getenv('CRM_CDN') ?: 'https://cdn.jsdelivr.net/npm');
    }
    return rtrim($cdn, '/');
}

/**
 * Entrega a resposta ao navegador e continua o processamento em seguida
 * (LiteSpeed da Hostinger: litespeed_finish_request; PHP-FPM: fastcgi_finish_request).
 */
function encerrar_resposta(): void
{
    ignore_user_abort(true);
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        header('Content-Length: 0');
        header('Connection: close');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }
}

/** Texto em minúsculas, sem acento e com espaços simples (comparação da frase inicial dos anúncios). */
function texto_normalizado(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($s, Normalizer::FORM_D);
        if (is_string($n)) {
            $s = preg_replace('/\p{Mn}+/u', '', $n) ?? $s;
        }
    } else {
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
    }
    $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? $s;
    return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
}

/**
 * Frase inicial de campanha (Etapa 5), sobre o texto já passado por texto_normalizado(): pelo menos 3 palavras
 * com 2 ou mais letras, ou 15 letras/números. Mesma regra em public_html/assets/js/campanhas.js.
 */
function frase_inicial_suficiente(string $norm): bool
{
    $palavras = 0;
    foreach (preg_split('/\s+/u', $norm, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
        if (preg_match_all('/\p{L}/u', $p) >= 2) {
            $palavras++;
        }
    }
    return $palavras >= 3 || preg_match_all('/[\p{L}\p{N}]/u', $norm) >= 15;
}

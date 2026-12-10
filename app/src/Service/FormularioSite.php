<?php
// Lote 3 (v1.3.0), item 3.3: configuração e código do formulário do site (Configurações > Padrões de venda).
// - Origens permitidas (CORS e conferência de Origin/Referer): chave site_origens, uma por linha; padrão
//   https://mobihauss.com.br e https://www.mobihauss.com.br.
// - Página de obrigado (envio sem JavaScript): chave site_obrigado_url; precisa ser https e de uma origem permitida.
// - Liga/desliga: site_form_ativo (padrão ligado). Texto do consentimento LGPD com versão (gravada em cada envio).
declare(strict_types=1);

final class FormularioSite
{
    public const ORIGENS_PADRAO = ['https://mobihauss.com.br', 'https://www.mobihauss.com.br'];
    public const VERSAO_CONSENTIMENTO = 'v1-2026-12';
    public const TEXTO_CONSENTIMENTO = 'Autorizo a Mobi Hauss a usar meu nome, WhatsApp e e-mail para falar comigo sobre o meu projeto de móveis, conforme a Política de Privacidade. Posso pedir a exclusão dos meus dados a qualquer momento.';

    public static function ativo(): bool
    {
        return (string) ConfiguracaoRepository::get('site_form_ativo', '1') !== '0';
    }

    /** Origens permitidas, normalizadas (esquema://host[:porta], sem barra no fim). */
    public static function origens(): array
    {
        $txt = ConfiguracaoRepository::get('site_origens');
        if ($txt === null) {
            return self::ORIGENS_PADRAO;
        }
        $r = [];
        foreach (preg_split('/[\s,]+/', (string) $txt) ?: [] as $o) {
            $n = self::normalizar($o);
            if ($n !== null) {
                $r[$n] = $n;
            }
        }
        return array_values($r);
    }

    /** "https://Site.com.br/" → "https://site.com.br"; inválida → null. http só para localhost/127.0.0.1 (teste). */
    public static function normalizar(string $o): ?string
    {
        $u = parse_url(trim($o));
        if (!is_array($u) || !isset($u['scheme'], $u['host']) || isset($u['user']) || isset($u['query']) || isset($u['fragment'])
            || (isset($u['path']) && $u['path'] !== '' && $u['path'] !== '/')) {
            return null;
        }
        $esq = strtolower($u['scheme']);
        $host = strtolower($u['host']);
        if ($esq !== 'https' && !($esq === 'http' && in_array($host, ['localhost', '127.0.0.1'], true))) {
            return null;
        }
        if (!preg_match('/^[a-z0-9.-]{1,190}$/', $host)) {
            return null;
        }
        return $esq . '://' . $host . (isset($u['port']) ? ':' . (int) $u['port'] : '');
    }

    public static function origemPermitida(string $origem, ?array $lista = null): bool
    {
        $n = $origem !== '' ? self::normalizar($origem) : null;
        return $n !== null && in_array($n, $lista ?? self::origens(), true);
    }

    /** Origem da requisição pelo cabeçalho Origin; sem ele, pelo Referer. null se nenhum dos dois. */
    public static function origemDaRequisicao(): ?string
    {
        $o = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($o !== '' && $o !== 'null') {
            return $o;
        }
        $ref = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if (is_array($ref) && isset($ref['scheme'], $ref['host'])) {
            return $ref['scheme'] . '://' . $ref['host'] . (isset($ref['port']) ? ':' . $ref['port'] : '');
        }
        return null;
    }

    public static function obrigadoUrl(): string
    {
        $u = trim((string) ConfiguracaoRepository::get('site_obrigado_url', ''));
        return $u !== '' && self::urlDoSite($u) ? $u : '';
    }

    /** URL https completa de uma origem permitida (página de obrigado). $lista: origens a usar (padrão: as gravadas). */
    public static function urlDoSite(string $u, ?array $lista = null): bool
    {
        $p = parse_url($u);
        if (!is_array($p) || !isset($p['scheme'], $p['host']) || isset($p['user']) || strlen($u) > 300 || preg_match('/[\s"<>\\\\]/', $u)) {
            return false;
        }
        return self::origemPermitida($p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''), $lista);
    }

    /** Endereço público que recebe o formulário. */
    public static function endpoint(): string
    {
        return url('/api/lead-site');
    }

    /** Salva a parte do formulário em Padrões de venda. Lança ErroValidacao. */
    public static function salvar(string $origens, string $obrigado, int $ativo): void
    {
        $lista = [];
        foreach (preg_split('/[\s,]+/', $origens) ?: [] as $o) {
            if (trim($o) === '') {
                continue;
            }
            $n = self::normalizar($o);
            if ($n === null) {
                throw new ErroValidacao('Formulário do site: endereço inválido em "origens" (use https://seudominio.com.br): ' . mb_substr($o, 0, 60));
            }
            $lista[$n] = $n;
        }
        if (count($lista) > 10) {
            throw new ErroValidacao('Formulário do site: no máximo 10 endereços permitidos.');
        }
        $obrigado = trim($obrigado);
        if ($obrigado !== '' && !self::urlDoSite($obrigado, array_values($lista))) {
            throw new ErroValidacao('Formulário do site: a página de obrigado precisa começar com um dos endereços permitidos (https).');
        }
        ConfiguracaoRepository::set('site_origens', implode("\n", $lista)); // só grava depois de conferir tudo
        ConfiguracaoRepository::set('site_obrigado_url', $obrigado);
        ConfiguracaoRepository::set('site_form_ativo', (string) $ativo);
    }

    /** Código HTML para colar no site (o mesmo de docs/formulario-site.html, com o endereço deste CRM). */
    public static function codigo(): string
    {
        $arq = APP_DIR . '/views/configuracoes/formulario_site_codigo.html';
        $html = (string) @file_get_contents($arq);
        return strtr($html, [
            '{{ENDPOINT}}' => self::endpoint(),
            '{{VERSAO}}' => self::VERSAO_CONSENTIMENTO,
            '{{CONSENTIMENTO}}' => self::TEXTO_CONSENTIMENTO,
        ]);
    }
}

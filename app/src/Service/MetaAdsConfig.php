<?php
// Configuração da Meta Marketing API (Etapa 5, só leitura).
// Conta de anúncios, versão e action_type ficam no banco (Configurações > Anúncios Meta);
// o token fica só no app/config.php (chave meta_ads.token), nunca no banco, na tela ou no log.
declare(strict_types=1);

final class MetaAdsConfig
{
    public const CONTA_PADRAO = 'act_3131376827060493';
    public const VERSAO_PADRAO = 'v27.0';
    /** Pesquisa de 08/12/2026: "Messaging Conversations Started" (ads-action-stats), vigente em `actions`. */
    public const ACTION_CONVERSA_PADRAO = 'onsite_conversion.messaging_conversation_started_7d';
    public const FUSO_CONTA_ESPERADO = 'America/Sao_Paulo';

    public static function token(): string
    {
        return trim((string) Config::get('meta_ads.token', ''));
    }

    public static function graphBase(): string
    {
        $b = rtrim((string) Config::get('meta_ads.graph_base', 'https://graph.facebook.com'), '/');
        return $b !== '' ? $b : 'https://graph.facebook.com';
    }

    /**
     * Confere meta_ads.graph_base: https em qualquer host; http só em 127.0.0.1/localhost (simulador local).
     * Sem usuário/senha, sem caminho, consulta ou fragmento. Devolve a mensagem de erro ou null.
     */
    public static function erroGraphBase(): ?string
    {
        return self::erroBase(self::graphBase(), 'meta_ads.graph_base');
    }

    /** Mesma regra para qualquer endereço base da Graph API (Etapa 6: conversoes.graph_base). */
    public static function erroBase(string $base, string $chave): ?string
    {
        $u = parse_url($base);
        if (!is_array($u) || !isset($u['scheme'], $u['host']) || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])
            || (isset($u['path']) && $u['path'] !== '')) {
            return $chave . ' inválido em app/config.php (use https://graph.facebook.com).';
        }
        $esquema = strtolower($u['scheme']);
        $host = strtolower($u['host']);
        if ($esquema === 'https') {
            return null;
        }
        if ($esquema === 'http' && in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return null;
        }
        return $chave . ' precisa usar https (http só é aceito para 127.0.0.1 ou localhost). Use https://graph.facebook.com.';
    }

    public static function emTeste(): bool
    {
        return self::graphBase() !== 'https://graph.facebook.com';
    }

    public static function versao(): string
    {
        $v = (string) ConfiguracaoRepository::get('meta_ads_graph_versao', self::VERSAO_PADRAO);
        return preg_match('/^v\d{1,3}\.\d{1,2}$/', $v) ? $v : self::VERSAO_PADRAO;
    }

    /** ID da conta no formato act_123... */
    public static function contaId(): string
    {
        $c = self::normalizarConta((string) ConfiguracaoRepository::get('meta_ads_conta_id', self::CONTA_PADRAO));
        return $c ?? self::CONTA_PADRAO;
    }

    /** Só os números da conta (link do Gerenciador de Anúncios). */
    public static function contaNumero(): string
    {
        return substr(self::contaId(), 4);
    }

    /** Aceita "act_123" ou "123" (5 a 25 dígitos). */
    public static function normalizarConta(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^(?:act_)?(\d{5,25})$/', $v, $m)) {
            return 'act_' . $m[1];
        }
        return null;
    }

    public static function actionConversa(): string
    {
        $a = (string) ConfiguracaoRepository::get('meta_ads_action_conversa', self::ACTION_CONVERSA_PADRAO);
        return preg_match('/^[a-z0-9_.]{3,100}$/', $a) ? $a : self::ACTION_CONVERSA_PADRAO;
    }

    public static function configurado(): bool
    {
        return self::token() !== '';
    }

    /** Aviso ativo de token/permissão (gravado pela última chamada recusada; apagado pela próxima que funcionar). */
    public static function alerta(): ?array
    {
        $a = json_decode((string) ConfiguracaoRepository::get('meta_ads_alerta', ''), true);
        return is_array($a) ? $a : null;
    }

    /** UTC até quando as chamadas ficam pausadas por limite de uso da Meta. */
    public static function pausadoAte(): ?string
    {
        $p = (string) ConfiguracaoRepository::get('meta_ads_pausado_ate', '');
        return ($p !== '' && $p > agora_utc()) ? $p : null;
    }

    /** Links do Gerenciador de Anúncios (formato da barra de endereço do Gerenciador; conferir com a conta real). */
    public static function linkGerenciador(string $nivel, string $id): string
    {
        $mapa = ['campanha' => ['campaigns', 'selected_campaign_ids'], 'conjunto' => ['adsets', 'selected_adset_ids'], 'anuncio' => ['ads', 'selected_ad_ids']];
        [$aba, $param] = $mapa[$nivel] ?? $mapa['campanha'];
        return 'https://adsmanager.facebook.com/adsmanager/manage/' . $aba . '?act=' . rawurlencode(self::contaNumero())
            . '&' . $param . '=' . rawurlencode($id);
    }
}

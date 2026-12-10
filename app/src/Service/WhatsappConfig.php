<?php
// Configuração do WhatsApp Cloud API. IDs e preferências ficam no banco (Configurações > WhatsApp);
// token e app secret ficam só no app/config.php (chave "whatsapp"), nunca no banco, na tela ou no log.
declare(strict_types=1);

final class WhatsappConfig
{
    public const VERSAO_PADRAO = 'v27.0';

    public static function phoneNumberId(): string
    {
        return (string) ConfiguracaoRepository::get('whatsapp_phone_number_id', '');
    }

    public static function wabaId(): string
    {
        return (string) ConfiguracaoRepository::get('whatsapp_waba_id', '');
    }

    public static function appId(): string
    {
        return (string) ConfiguracaoRepository::get('whatsapp_app_id', '');
    }

    /** ID da configuração do Facebook Login for Business (cadastro da Coexistência). Não é segredo. */
    public static function esConfigId(): string
    {
        return (string) ConfiguracaoRepository::get('whatsapp_es_config_id', '');
    }

    public static function versao(): string
    {
        $v = (string) ConfiguracaoRepository::get('whatsapp_graph_versao', self::VERSAO_PADRAO);
        return preg_match('/^v\d{1,3}\.\d{1,2}$/', $v) ? $v : self::VERSAO_PADRAO;
    }

    public static function verifyToken(): string
    {
        return (string) ConfiguracaoRepository::get('whatsapp_verify_token', '');
    }

    public static function token(): string
    {
        return trim((string) Config::get('whatsapp.token', ''));
    }

    public static function appSecret(): string
    {
        return trim((string) Config::get('whatsapp.app_secret', ''));
    }

    /** URL base da Graph API (só muda em teste, para o servidor falso local). */
    public static function graphBase(): string
    {
        $b = rtrim((string) Config::get('whatsapp.graph_base', 'https://graph.facebook.com'), '/');
        return $b !== '' ? $b : 'https://graph.facebook.com';
    }

    /** Mesma regra de meta_ads.graph_base e conversoes.graph_base (MetaAdsConfig::erroBase). Erro ou null. */
    public static function erroGraphBase(): ?string
    {
        return MetaAdsConfig::erroBase(self::graphBase(), 'whatsapp.graph_base');
    }

    public static function templatesAtivos(): bool
    {
        return ConfiguracaoRepository::get('whatsapp_templates_ativos', '0') === '1';
    }

    public static function cotaServicoMensal(): int
    {
        return max(0, (int) ConfiguracaoRepository::get('whatsapp_cota_servico_mensal', '1000'));
    }

    public static function retencaoMidiaDias(): int
    {
        return max(0, (int) ConfiguracaoRepository::get('whatsapp_retencao_midia_dias', '180'));
    }

    public static function alertaEspacoMb(): int
    {
        return max(0, (int) ConfiguracaoRepository::get('whatsapp_alerta_espaco_mb', '2048'));
    }

    /**
     * Regra A (decisão de 08/12/2026, a confirmar pela usuária): importar do histórico da Coexistência só as conversas
     * de números que já são contatos do CRM. Para importar todos, gravar '0' em configuracoes.whatsapp_historico_so_contatos.
     */
    public static function historicoSoContatos(): bool
    {
        return ConfiguracaoRepository::get('whatsapp_historico_so_contatos', '1') !== '0';
    }

    /** Pronto para enviar e baixar mídia? */
    public static function prontoParaEnviar(): bool
    {
        return self::token() !== '' && self::phoneNumberId() !== '';
    }
}

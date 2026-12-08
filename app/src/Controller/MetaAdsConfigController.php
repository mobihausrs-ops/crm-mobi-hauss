<?php
// Configurações > Anúncios Meta (só gestor): conta de anúncios, versão da API, action_type de conversa,
// status do token (testar), última sincronização, erros, uso da Meta, horários do cron e carga inicial.
// O token nunca aparece aqui: a tela só diz se está preenchido no app/config.php.
declare(strict_types=1);

final class MetaAdsConfigController
{
    public static function dadosAba(): array
    {
        $j = static fn(string $chave) => is_array($x = json_decode((string) ConfiguracaoRepository::get($chave, ''), true)) ? $x : null;
        return [
            'meta' => [
                'conta' => MetaAdsConfig::contaId(),
                'versao' => MetaAdsConfig::versao(),
                'acao' => MetaAdsConfig::actionConversa(),
            ],
            'tokenOk' => MetaAdsConfig::configurado(),
            'emTeste' => MetaAdsConfig::emTeste(),
            'statusToken' => $j('meta_ads_status_token'),
            'alerta' => MetaAdsConfig::alerta(),
            'ultimoErro' => $j('meta_ads_ultimo_erro'),
            'uso' => $j('meta_ads_uso'),
            'conferencia' => $j('meta_ads_conferencia'),
            'pausadoAte' => MetaAdsConfig::pausadoAte(),
            'estruturaOk' => ConfiguracaoRepository::get('meta_ads_estrutura_ok_em'),
            'insightsDia' => ConfiguracaoRepository::get('meta_ads_insights_dia'),
            'insightsOkAte' => ConfiguracaoRepository::get('meta_ads_insights_ok_ate'),
            'releitura' => ConfiguracaoRepository::get('meta_ads_releitura'),
            'diasSemInsights' => MetaSync::diasSemInsights(),
            'erroGraphBase' => MetaAdsConfig::erroGraphBase(),
            'carga' => CampanhasController::cargaPublica(MetaSync::carga()),
            'execucoes' => Db::todas('SELECT tipo, origem, periodo_de, periodo_ate, ok, resumo, erro, iniciado_em FROM meta_sync_execucoes ORDER BY id DESC LIMIT 10'),
            'fusoLoja' => fuso_exibicao()->getName(),
            'cronUltimo' => ConfiguracaoRepository::get('cron_ultima_execucao'),
        ];
    }

    public static function salvar(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=meta';
        $conta = MetaAdsConfig::normalizarConta(post_texto('conta', 40));
        if ($conta === null) {
            Retorno::erro('ID da conta de anúncios: use act_ seguido dos números (ex.: act_3131376827060493).', $volta);
        }
        $versao = post_texto('versao', 10);
        if (!preg_match('/^v\d{1,3}\.\d{1,2}$/', $versao)) {
            Retorno::erro('Versão da Graph API no formato v27.0.', $volta);
        }
        $acao = post_texto('acao', 100);
        if (!preg_match('/^[a-z0-9_.]{3,100}$/', $acao)) {
            Retorno::erro('Tipo de ação inválido (ex.: ' . MetaAdsConfig::ACTION_CONVERSA_PADRAO . ').', $volta);
        }
        $antes = ['conta' => MetaAdsConfig::contaId(), 'versao' => MetaAdsConfig::versao(), 'acao' => MetaAdsConfig::actionConversa()];
        ConfiguracaoRepository::set('meta_ads_conta_id', $conta);
        ConfiguracaoRepository::set('meta_ads_graph_versao', $versao);
        ConfiguracaoRepository::set('meta_ads_action_conversa', $acao);
        if ($antes['conta'] !== $conta) {
            // Outra conta: o próximo cron lê a estrutura e os insights de novo
            ConfiguracaoRepository::set('meta_ads_estrutura_ok_em', null);
            ConfiguracaoRepository::set('meta_ads_insights_dia', null);
            ConfiguracaoRepository::set('meta_ads_insights_ok_ate', null);
            ConfiguracaoRepository::set('meta_ads_releitura', null);
            ConfiguracaoRepository::set('meta_ads_status_token', null);
            ConfiguracaoRepository::set('meta_ads_alerta', null);
        }
        Auditoria::registrar('meta_ads_config_salva', 'configuracoes', 'meta_ads', ['antes' => $antes, 'depois' => ['conta' => $conta, 'versao' => $versao, 'acao' => $acao]]);
        Retorno::ok('Configurações dos anúncios salvas.', $volta);
    }

    public static function testar(): void
    {
        Acesso::exigirGestor();
        $volta = '/configuracoes?aba=meta';
        if (!MetaAdsConfig::configurado()) {
            Retorno::erro('Token não configurado: preencha meta_ads.token em app/config.php.', $volta);
        }
        $r = MetaSync::testarToken(Auth::id());
        Auditoria::registrar('meta_ads_token_testado', 'configuracoes', 'meta_ads', ['ok' => $r['ok']]);
        if (!$r['ok']) {
            Retorno::erro('Token recusado: ' . $r['erro'], $volta);
        }
        $aviso = ($r['fuso'] ?? '') !== '' && $r['fuso'] !== fuso_exibicao()->getName()
            ? ' Atenção: o fuso da conta (' . $r['fuso'] . ') é diferente do fuso da loja (' . fuso_exibicao()->getName() . ').' : '';
        Retorno::ok('Token funcionando. ' . $r['resumo'] . '.' . $aviso, $volta);
    }
}

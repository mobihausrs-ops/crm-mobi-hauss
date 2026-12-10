<?php
// Lote 3 (v1.3.0): parte nova de Configurações > Padrões de venda (só gestor; chamada por PadroesVendaController::salvar,
// que já exigiu o gestor e o CSRF). Comissão por vendedor (3.2), aviso de parcela (3.1) e formulário do site (3.3).
// Confere tudo antes de gravar; erro → aviso e volta para a aba sem gravar esta parte.
declare(strict_types=1);

final class PadroesLote3
{
    public static function dados(array $usuariosAtivos): array
    {
        return [
            'usuariosAtivos' => $usuariosAtivos, 'percentuais' => Comissoes::percentuais(), 'diasAviso' => Financeiro::diasAviso(),
            'origens' => FormularioSite::origens(), 'obrigado' => (string) ConfiguracaoRepository::get('site_obrigado_url', ''),
            'formAtivo' => FormularioSite::ativo(), 'codigo' => FormularioSite::codigo(), 'endpoint' => FormularioSite::endpoint(),
            'leadadsAtivo' => LeadAds::ativo(),
        ];
    }

    public static function salvar(): void
    {
        if (AtualizacaoBanco::pendente() || !isset($_POST['_lote3'])) {
            return;
        }
        $dias = post_texto('financeiro_dias_aviso', 2);
        if ($dias !== '' && (!ctype_digit($dias) || (int) $dias > 30)) {
            self::erro('Aviso de parcela: informe de 0 a 30 dias.');
        }
        $com = $_POST['comissao'] ?? [];
        try {
            // Confere tudo antes de gravar qualquer parte
            foreach (is_array($com) ? $com : [] as $v) {
                if (!is_string($v) || Dinheiro::percentualDoTexto(mb_substr($v, 0, 8)) === null) {
                    throw new ErroValidacao('Comissão: informe um percentual entre 0 e 100.');
                }
            }
            $origens = post_texto('site_origens', 2000);
            $obrigado = post_texto('site_obrigado_url', 300);
            FormularioSite::salvar($origens, $obrigado, post_bool('site_form_ativo'));
            $mudou = Comissoes::salvarPercentuais(is_array($com) ? $com : [], (int) Auth::id());
        } catch (ErroValidacao $e) {
            self::erro($e->getMessage());
        }
        if ($dias !== '') {
            ConfiguracaoRepository::set(Financeiro::CHAVE_DIAS, (string) (int) $dias);
        }
        Auditoria::registrar('padroes_lote3_editados', 'configuracoes', null, [
            'financeiro_dias_aviso' => Financeiro::diasAviso(), 'comissoes_alteradas' => count($mudou),
            'site_origens' => FormularioSite::origens(), 'site_obrigado' => FormularioSite::obrigadoUrl() !== '', 'site_form_ativo' => FormularioSite::ativo() ? 1 : 0,
        ]);
    }

    private static function erro(string $msg): never
    {
        Flash::erro($msg);
        redirecionar('/configuracoes?aba=vendas');
    }
}

<?php
// Configurações > Padrões de venda (só gestor). Padrões de negócio da usuária, editáveis aqui:
// Lote 1: vendedor padrão dos leads novos (1.1) e itens do checklist de qualificação (1.4).
// Lote 2: limite de desconto sem aprovação (2.4), logotipo da proposta (2.1) e follow-up mensal (2.3).
declare(strict_types=1);

final class PadroesVendaController
{
    public static function dadosAba(): array
    {
        return [
            'usuariosAtivos' => Db::todas("SELECT id, nome, perfil FROM usuarios WHERE ativo = 1 AND perfil <> 'montador' ORDER BY nome"),
            'vendedorPadrao' => VendedorPadrao::configurado(),
            'vendedorEfetivo' => VendedorPadrao::id(),
            'itensQualificacao' => Qualificacao::itens(),
            'lote2' => !AtualizacaoBanco::pendente(),
            'descontoMax' => DescontoAprovacao::limite(),
            'logoProposta' => PropostaImagens::logoDataUri(),
            'followupMensal' => CicloLongo::mensalAtivo(),
        ];
    }

    public static function salvar(): void
    {
        Acesso::exigirGestor();
        $vend = (int) ($_POST['vendedor_padrao_id'] ?? 0);
        if ($vend !== 0 && $vend !== VendedorPadrao::configurado() && (int) Db::valor("SELECT ativo FROM usuarios WHERE id = ? AND perfil <> 'montador'", [$vend]) !== 1) {
            Flash::erro('Escolha um usuário ativo para vendedor padrão.');
            redirecionar('/configuracoes?aba=vendas');
        }
        // Lote 2: desconto máximo (0 a 100, vírgula ou ponto), logotipo e follow-up mensal
        $desc = str_replace(',', '.', post_texto('desconto_max_percent', 6));
        if ($desc !== '' && (!is_numeric($desc) || (float) $desc < 0 || (float) $desc > 100)) {
            Flash::erro('Informe o desconto máximo entre 0 e 100%.');
            redirecionar('/configuracoes?aba=vendas');
        }
        PadroesLote3::salvar(); // Lote 3: aviso de parcela, comissão por vendedor e formulário do site (confere e grava; erro volta)
        try {
            $logo = isset($_POST['remover_logo']) ? null : PropostaImagens::salvarLogo($_FILES['logo'] ?? null);
        } catch (ErroValidacao $e) {
            Flash::erro('Logotipo: ' . $e->getMessage() . ' (até 1 MB).');
            redirecionar('/configuracoes?aba=vendas');
        }
        if (isset($_POST['remover_logo'])) {
            PropostaImagens::removerLogo();
        }
        if ($desc !== '') {
            ConfiguracaoRepository::set(DescontoAprovacao::CHAVE, number_format((float) $desc, 2, '.', ''));
        }
        if (isset($_POST['_lote2'])) { // formulário da v1.2 (o da v1.1 não tem o campo e não desliga o follow-up)
            ConfiguracaoRepository::set(CicloLongo::CHAVE_MENSAL, (string) post_bool('followup_mensal'));
        }
        $itens = Qualificacao::deTexto(post_texto('qualificacao_itens', 3000));
        ConfiguracaoRepository::set(VendedorPadrao::CHAVE, (string) $vend);
        ConfiguracaoRepository::set(Qualificacao::CHAVE, json_encode($itens, JSON_UNESCAPED_UNICODE));
        $aplicados = VendedorPadrao::aplicarSemVendedor();
        Auditoria::registrar('padroes_venda_editados', 'configuracoes', null, ['vendedor_padrao_id' => $vend, 'itens_qualificacao' => count($itens), 'leads_sem_vendedor_atribuidos' => $aplicados,
            'desconto_max_percent' => DescontoAprovacao::limite(), 'logo' => isset($_POST['remover_logo']) ? 'removido' : ($logo ? 'trocado' : 'mantido'), 'followup_mensal' => CicloLongo::mensalAtivo() ? 1 : 0]);
        Flash::sucesso('Padrões de venda salvos.' . ($aplicados ? ' ' . $aplicados . ' lead(s) sem responsável passaram para o vendedor padrão.' : ''));
        redirecionar('/configuracoes?aba=vendas');
    }
}

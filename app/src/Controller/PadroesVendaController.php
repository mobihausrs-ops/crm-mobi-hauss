<?php
// Configurações > Padrões de venda (só gestor). Padrões de negócio da usuária, editáveis aqui:
// Lote 1: vendedor padrão dos leads novos (1.1) e itens do checklist de qualificação (1.4).
declare(strict_types=1);

final class PadroesVendaController
{
    public static function dadosAba(): array
    {
        return [
            'usuariosAtivos' => Db::todas("SELECT id, nome, perfil FROM usuarios WHERE ativo = 1 ORDER BY nome"),
            'vendedorPadrao' => VendedorPadrao::configurado(),
            'vendedorEfetivo' => VendedorPadrao::id(),
            'itensQualificacao' => Qualificacao::itens(),
        ];
    }

    public static function salvar(): void
    {
        Acesso::exigirGestor();
        $vend = (int) ($_POST['vendedor_padrao_id'] ?? 0);
        if ($vend !== 0 && $vend !== VendedorPadrao::configurado() && (int) Db::valor('SELECT ativo FROM usuarios WHERE id = ?', [$vend]) !== 1) {
            Flash::erro('Escolha um usuário ativo para vendedor padrão.');
            redirecionar('/configuracoes?aba=vendas');
        }
        $itens = Qualificacao::deTexto(post_texto('qualificacao_itens', 3000));
        ConfiguracaoRepository::set(VendedorPadrao::CHAVE, (string) $vend);
        ConfiguracaoRepository::set(Qualificacao::CHAVE, json_encode($itens, JSON_UNESCAPED_UNICODE));
        $aplicados = VendedorPadrao::aplicarSemVendedor();
        Auditoria::registrar('padroes_venda_editados', 'configuracoes', null, ['vendedor_padrao_id' => $vend, 'itens_qualificacao' => count($itens), 'leads_sem_vendedor_atribuidos' => $aplicados]);
        Flash::sucesso('Padrões de venda salvos.' . ($aplicados ? ' ' . $aplicados . ' lead(s) sem responsável passaram para o vendedor padrão.' : ''));
        redirecionar('/configuracoes?aba=vendas');
    }
}

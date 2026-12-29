<?php
// Relatórios (28/12/2026): telas para apresentar, com o mês escolhido no seletor.
// - /relatorios/gestao: relatório de gestão para os proprietários (SÓ gestor; investimento, custos e ROAS).
// - /relatorios/comercial: painel da equipe comercial (gestor, vendedor e comercial; cada um no próprio escopo).
// ?apresentar=1 abre o mesmo conteúdo sem o menu do CRM (layout relatorios/layout), para projetar ou deixar na TV.
// "Salvar PDF" é a impressão do navegador (CSS de impressão em relatorios.css), sem biblioteca.
// Os números vêm do cache de 5 minutos dos painéis (PainelCache), com chave por mês e por escopo do perfil.
declare(strict_types=1);

final class RelatoriosController
{
    public static function gestao(): void
    {
        Acesso::exigirGestor();
        $f = RelatorioMes::filtro($_GET['mes'] ?? null);
        [$d, $geradoEm] = PainelCache::obter('relatorio_gestao', RelatorioMes::chave($f), static fn() => RelatorioGestao::dados($f));
        self::render('relatorios/gestao', 'Relatório de gestão', 'relatorio_gestao', $f, $d, $geradoEm);
    }

    public static function comercial(): void
    {
        $f = RelatorioMes::filtro($_GET['mes'] ?? null);
        [$d, $geradoEm] = PainelCache::obter('relatorio_comercial', RelatorioMes::chave($f), static fn() => RelatorioComercial::dados($f));
        self::render('relatorios/comercial', 'Painel comercial', 'relatorio_comercial', $f, $d, $geradoEm);
    }

    private static function render(string $view, string $titulo, string $menu, array $f, array $d, string $geradoEm): void
    {
        $apresentar = ($_GET['apresentar'] ?? '') === '1';
        $dados = [
            'titulo' => $titulo, 'menuAtivo' => $menu, 'f' => $f, 'd' => $d, 'geradoEm' => $geradoEm,
            'meses' => RelatorioMes::opcoes(),
            'apresentar' => $apresentar,
            'rota' => $view === 'relatorios/gestao' ? '/relatorios/gestao' : '/relatorios/comercial',
            'usaChart' => true,
            'scriptsExtras' => ['js/relatorios.js'],
            'cssExtras' => ['css/relatorios.css'],
            'classeBody' => 'pagina-relatorio',
            'atualizarSozinho' => $apresentar && $view === 'relatorios/comercial', // TV da loja: recarrega a cada 5 min
        ];
        View::render($view, $dados, $apresentar ? 'relatorios/layout' : 'layout/app');
    }
}

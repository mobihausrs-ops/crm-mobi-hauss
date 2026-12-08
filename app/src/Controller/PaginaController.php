<?php
// Início e páginas "Em breve" das etapas futuras.
declare(strict_types=1);

final class PaginaController
{
    public static function inicio(): void
    {
        // Etapa 7: meta do mês, vendas, ROAS (só gestor) e conversas sem resposta, com cache de 5 min
        [$painel, $geradoEm] = PainelCache::obter('inicio', ['dia' => Periodo::hojeLocal()], static fn() => PainelInicio::dados());
        View::render('paginas/inicio', ['titulo' => 'Início', 'menuAtivo' => 'inicio', 'painel' => $painel, 'geradoEm' => $geradoEm, 'scriptsExtras' => ['js/painel.js']]);
    }

    public static function emBreve(string $menu, string $titulo, string $etapa): void
    {
        View::render('paginas/em_breve', ['titulo' => $titulo, 'menuAtivo' => $menu, 'etapa' => $etapa]);
    }
}

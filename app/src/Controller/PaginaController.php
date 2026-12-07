<?php
// Início e páginas "Em breve" das etapas futuras.
declare(strict_types=1);

final class PaginaController
{
    public static function inicio(): void
    {
        View::render('paginas/inicio', ['titulo' => 'Início', 'menuAtivo' => 'inicio']);
    }

    public static function emBreve(string $menu, string $titulo, string $etapa): void
    {
        View::render('paginas/em_breve', ['titulo' => $titulo, 'menuAtivo' => $menu, 'etapa' => $etapa]);
    }
}

<?php
// Paginação simples. Espera: $total, $pagina, $porPagina, $baseUrl (com ? ou & no fim)
$paginas = (int) max(1, ceil($total / max(1, $porPagina)));
if ($paginas <= 1) {
    return;
}
?>
<nav aria-label="Páginas" class="mt-3">
  <ul class="pagination flex-wrap">
    <li class="page-item<?= $pagina <= 1 ? ' disabled' : '' ?>"><a class="page-link" href="<?= h($baseUrl . 'p=' . max(1, $pagina - 1)) ?>">Anterior</a></li>
    <li class="page-item disabled"><span class="page-link">Página <?= (int) $pagina ?> de <?= $paginas ?></span></li>
    <li class="page-item<?= $pagina >= $paginas ? ' disabled' : '' ?>"><a class="page-link" href="<?= h($baseUrl . 'p=' . min($paginas, $pagina + 1)) ?>">Próxima</a></li>
  </ul>
</nav>

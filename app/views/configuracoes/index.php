<ul class="nav nav-tabs abas-rolaveis mb-3">
  <?php foreach (ConfiguracoesController::ABAS as $chave => $rotulo): ?>
  <li class="nav-item">
    <a class="nav-link<?= $aba === $chave ? ' active' : '' ?>" href="<?= h(url('/configuracoes?aba=' . $chave)) ?>"<?= $aba === $chave ? ' aria-current="page"' : '' ?>><?= h($rotulo) ?></a>
  </li>
  <?php endforeach; ?>
</ul>
<?php echo View::capturar('configuracoes/aba_' . $aba, get_defined_vars()); ?>

<ul class="nav nav-tabs abas-rolaveis mb-3">
  <?php foreach (['leads' => ['/leads', 'Leads'], 'mornos' => ['/leads/mornos', 'Mornos'], 'finalizados' => ['/leads/finalizados', 'Finalizados'], 'contatos' => ['/contatos', 'Contatos']] as $chave => [$link, $rotulo]): ?>
  <li class="nav-item"><a class="nav-link<?= $ativa === $chave ? ' active' : '' ?>" href="<?= h(url($link)) ?>"<?= $ativa === $chave ? ' aria-current="page"' : '' ?>><?= h($rotulo) ?></a></li>
  <?php endforeach; ?>
</ul>

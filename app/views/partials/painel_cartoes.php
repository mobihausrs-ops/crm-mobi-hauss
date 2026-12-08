<?php
// Cartões de indicadores com comparação ao período anterior. $cartoes (lista), $rotuloAnterior.
?>
<div class="row g-2 g-md-3 mb-4 cartoes-painel">
  <?php foreach ($cartoes as $c):
      $delta = PainelFormato::delta($c);
      $valor = PainelFormato::valor($c['valor'], $c['formato']);
  ?>
  <div class="col-6 col-md-4 col-xl-3">
    <div class="card h-100 cartao-indicador" data-indicador="<?= h($c['chave']) ?>">
      <div class="card-body">
        <h2 class="cartao-rotulo"><?= h($c['rotulo']) ?></h2>
        <p class="cartao-valor<?= mb_strlen($valor) > 12 ? ' cartao-valor-longo' : '' ?> mb-1" data-valor><?= h($valor) ?></p>
        <p class="cartao-delta mb-1">
          <?php if (in_array($c['chave'], ['sem_resposta', 'followups'], true) || !empty($c['atual'])): ?>
          <span class="text-body-secondary">situação atual</span>
          <?php elseif ($delta === null): ?>
          <span class="text-body-secondary">sem comparação (anterior: <span class="text-nowrap"><?= h(PainelFormato::valor($c['anterior'], $c['formato'])) ?></span>)</span>
          <?php else: ?>
          <span class="<?= h($delta['classe']) ?>"><i class="bi <?= h($delta['icone']) ?>" aria-hidden="true"></i>
            <span class="visually-hidden"><?= h($delta['leitura']) ?></span><span aria-hidden="true"><?= h($delta['texto']) ?></span></span>
          <?php if ($delta['texto'] !== 'antes era 0'): ?>
          <span class="text-body-secondary">· antes <span class="text-nowrap"><?= h(PainelFormato::valor($c['anterior'], $c['formato'])) ?></span></span>
          <?php endif; ?>
          <?php endif; ?>
        </p>
        <?php if ($c['nota'] !== ''): ?><p class="cartao-nota mb-0"><?= h($c['nota']) ?></p><?php endif; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

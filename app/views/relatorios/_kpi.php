<?php
// Cartão de indicador dos relatórios. Recebe $c (cartão no formato dos painéis: valor, anterior, formato, sobe_bom)
// ou $valorTexto pronto; $rotulo, $nota e $destaque opcionais. A variação vem de PainelFormato::delta.
$valorTexto ??= isset($c) && $c ? PainelFormato::valor($c['valor'], $c['formato']) : '—';
$delta = isset($c) && $c && !((float) $c['valor'] == 0.0 && (float) $c['anterior'] == 0.0) ? PainelFormato::delta($c) : null; // 0 e 0: sem seta
$antTexto = isset($c) && $c && $c['anterior'] !== null ? PainelFormato::valor($c['anterior'], $c['formato']) : null;
?>
<div class="rel-kpi<?= !empty($destaque) ? ' rel-kpi-destaque' : '' ?>">
  <p class="rel-kpi-rotulo"><?= h($rotulo) ?></p>
  <p class="rel-kpi-valor"><?= h($valorTexto) ?></p>
  <?php if ($delta): ?>
  <p class="rel-kpi-delta <?= h($delta['classe']) ?>"><i class="bi <?= h($delta['icone']) ?>" aria-hidden="true"></i><span class="visually-hidden"><?= h($delta['leitura']) ?>.</span> <?= h($delta['texto']) ?><?php if ($antTexto !== null): ?> <span class="rel-kpi-ant">· antes <?= h($antTexto) ?></span><?php endif; ?></p>
  <?php endif; ?>
  <?php if (!empty($nota)): ?><p class="rel-kpi-nota"><?= h($nota) ?></p><?php endif; ?>
</div>

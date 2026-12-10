<?php
// Lote 1 (1.4): checklist de qualificação na ficha. $op, $base, $suf
$itensQ = Qualificacao::itens();
if (!$itensQ) {
    return;
}
$marcadosQ = Qualificacao::marcados($op);
$faltamQ = Qualificacao::faltam($op);
?>
<section class="mb-3" aria-labelledby="qualq<?= $suf ?>">
  <h3 class="h6 mb-1" id="qualq<?= $suf ?>">Checklist de qualificação
    <?php if (!$faltamQ): ?><span class="badge text-bg-success ms-1">completo</span><?php else: ?><span class="badge text-bg-secondary ms-1"><?= count($itensQ) - count($faltamQ) ?> de <?= count($itensQ) ?></span><?php endif; ?>
  </h3>
  <p class="small text-body-secondary mb-2">Para marcar o lead como qualificado, todos os itens precisam estar marcados. Ao completar, o lead passa a qualificado.</p>
  <form method="post" action="<?= h($base . '/qualificacao') ?>" data-ajax>
    <?= Csrf::campo() ?>
    <?php foreach ($itensQ as $i => $item): ?>
    <div class="form-check linha-check mb-1">
      <input class="form-check-input" type="checkbox" name="itens[]" value="<?= h($item) ?>" id="q<?= $suf . '_' . $i ?>"<?= in_array($item, $marcadosQ, true) ? ' checked' : '' ?>>
      <label class="form-check-label flex-grow-1 py-2" for="q<?= $suf . '_' . $i ?>"><?= h($item) ?></label>
    </div>
    <?php endforeach; ?>
    <button class="btn btn-outline-primary mt-1" type="submit">Salvar checklist</button>
  </form>
</section>

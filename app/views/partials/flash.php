<?php foreach (Flash::pegar() as $f): ?>
<div class="alert alert-<?= h($f['tipo']) ?> alert-dismissible fade show" role="<?= $f['tipo'] === 'danger' ? 'alert' : 'status' ?>">
  <?= h($f['msg']) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
</div>
<?php endforeach; ?>

<?php View::partial('abas_leads', ['ativa' => 'contatos']); ?>
<form method="post" action="<?= h(url('/contatos/salvar')) ?>" class="card">
  <?= Csrf::campo() ?>
  <div class="card-body">
    <?= View::capturar('contatos/campos', ['c' => $c]) ?>
  </div>
  <div class="card-footer bg-transparent d-flex gap-2">
    <button class="btn btn-primary" type="submit">Salvar contato</button>
    <a class="btn btn-outline-secondary" href="<?= h(url('/contatos')) ?>">Cancelar</a>
  </div>
</form>

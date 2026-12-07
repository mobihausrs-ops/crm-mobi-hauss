<div class="card shadow-sm">
  <div class="card-body p-4">
    <h1 class="h4 mb-3">Criar nova senha</h1>
    <form method="post" action="<?= h(url('/redefinir-senha')) ?>" novalidate>
      <?= Csrf::campo() ?>
      <input type="hidden" name="token" value="<?= h($token) ?>">
      <div class="mb-3">
        <label for="senha" class="form-label">Nova senha</label>
        <input type="password" class="form-control" id="senha" name="senha" maxlength="200" required autocomplete="new-password" aria-describedby="regrasSenha">
        <?php View::partial('regras_senha'); ?>
      </div>
      <div class="mb-3">
        <label for="senha_confirmacao" class="form-label">Repita a nova senha</label>
        <input type="password" class="form-control" id="senha_confirmacao" name="senha_confirmacao" maxlength="200" required autocomplete="new-password">
      </div>
      <button type="submit" class="btn btn-primary w-100">Salvar nova senha</button>
    </form>
  </div>
</div>

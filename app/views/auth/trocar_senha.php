<div class="row">
  <div class="col-12 col-md-8 col-lg-5">
    <div class="card">
      <div class="card-body">
        <form method="post" action="<?= h(url('/conta/senha')) ?>" novalidate>
          <?= Csrf::campo() ?>
          <div class="mb-3">
            <label for="senha_atual" class="form-label">Senha atual</label>
            <input type="password" class="form-control" id="senha_atual" name="senha_atual" maxlength="200" required autocomplete="current-password">
          </div>
          <div class="mb-3">
            <label for="senha" class="form-label">Nova senha</label>
            <input type="password" class="form-control" id="senha" name="senha" maxlength="200" required autocomplete="new-password" aria-describedby="regrasSenha">
            <?php View::partial('regras_senha'); ?>
          </div>
          <div class="mb-3">
            <label for="senha_confirmacao" class="form-label">Repita a nova senha</label>
            <input type="password" class="form-control" id="senha_confirmacao" name="senha_confirmacao" maxlength="200" required autocomplete="new-password">
          </div>
          <button type="submit" class="btn btn-primary">Trocar senha</button>
        </form>
      </div>
    </div>
  </div>
</div>

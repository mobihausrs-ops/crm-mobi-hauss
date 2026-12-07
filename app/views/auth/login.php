<div class="card shadow-sm">
  <div class="card-body p-4">
    <h1 class="h4 mb-3">Entrar</h1>
    <form method="post" action="<?= h(url('/login')) ?>" novalidate>
      <?= Csrf::campo() ?>
      <div class="mb-3">
        <label for="email" class="form-label">E-mail</label>
        <input type="email" class="form-control" id="email" name="email" maxlength="190" required autocomplete="username" autofocus value="<?= h($antigos['email'] ?? '') ?>">
      </div>
      <div class="mb-3">
        <label for="senha" class="form-label">Senha</label>
        <div class="input-group">
          <input type="password" class="form-control" id="senha" name="senha" maxlength="200" required autocomplete="current-password">
          <button class="btn btn-outline-secondary" type="button" data-mostrar-senha="senha" aria-label="Mostrar senha"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" value="1" id="lembrar" name="lembrar">
        <label class="form-check-label" for="lembrar">Lembrar de mim neste aparelho por 30 dias</label>
      </div>
      <button type="submit" class="btn btn-primary w-100">Entrar</button>
    </form>
    <div class="text-center mt-3">
      <a href="<?= h(url('/esqueci-senha')) ?>" class="link-alvo">Esqueci minha senha</a>
    </div>
  </div>
</div>

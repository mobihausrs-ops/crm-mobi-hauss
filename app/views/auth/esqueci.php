<div class="card shadow-sm">
  <div class="card-body p-4">
    <h1 class="h4 mb-2">Recuperar senha</h1>
    <p class="text-body-secondary">Informe o e-mail de acesso. Se ele estiver cadastrado, enviaremos um link para criar uma nova senha. O link vale por 1 hora.</p>
    <form method="post" action="<?= h(url('/esqueci-senha')) ?>" novalidate>
      <?= Csrf::campo() ?>
      <div class="mb-3">
        <label for="email" class="form-label">E-mail</label>
        <input type="email" class="form-control" id="email" name="email" maxlength="190" required autocomplete="username" autofocus>
      </div>
      <button type="submit" class="btn btn-primary w-100">Enviar link</button>
    </form>
    <div class="text-center mt-3">
      <a href="<?= h(url('/login')) ?>" class="link-alvo">Voltar para o login</a>
    </div>
  </div>
</div>

<form method="post" action="<?= h(url('/configuracoes/empresa/salvar')) ?>" class="card">
  <?= Csrf::campo() ?>
  <div class="card-body row g-3">
    <div class="col-12 col-md-6">
      <label class="form-label" for="empresa_nome">Nome da empresa</label>
      <input class="form-control" id="empresa_nome" name="empresa_nome" maxlength="120" required value="<?= h($empresa['empresa_nome']) ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label" for="empresa_cnpj">CNPJ</label>
      <input class="form-control" id="empresa_cnpj" name="empresa_cnpj" maxlength="18" inputmode="numeric" value="<?= h($empresa['empresa_cnpj']) ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label" for="empresa_whatsapp">WhatsApp da loja</label>
      <input class="form-control" id="empresa_whatsapp" name="empresa_whatsapp" maxlength="20" inputmode="tel" placeholder="55 + DDD + número" value="<?= h($empresa['empresa_whatsapp']) ?>">
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label" for="empresa_email">E-mail</label>
      <input type="email" class="form-control" id="empresa_email" name="empresa_email" maxlength="190" value="<?= h($empresa['empresa_email']) ?>">
    </div>
    <div class="col-12">
      <label class="form-label" for="empresa_endereco">Endereço</label>
      <input class="form-control" id="empresa_endereco" name="empresa_endereco" maxlength="255" value="<?= h($empresa['empresa_endereco']) ?>">
    </div>
    <div class="col-8 col-md-6">
      <label class="form-label" for="empresa_cidade">Cidade</label>
      <input class="form-control" id="empresa_cidade" name="empresa_cidade" maxlength="100" value="<?= h($empresa['empresa_cidade']) ?>">
    </div>
    <div class="col-4 col-md-2">
      <label class="form-label" for="empresa_uf">UF</label>
      <input class="form-control text-uppercase" id="empresa_uf" name="empresa_uf" maxlength="2" value="<?= h($empresa['empresa_uf']) ?>">
    </div>
  </div>
  <div class="card-footer bg-transparent">
    <button class="btn btn-primary" type="submit">Salvar dados</button>
  </div>
</form>

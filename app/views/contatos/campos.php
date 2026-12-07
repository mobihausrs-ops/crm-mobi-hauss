<?php // Campos do formulário de contato. Espera: $c ?>
<div class="row g-3">
  <div class="col-12 col-md-6">
    <label class="form-label" for="nome">Nome</label>
    <input class="form-control" id="nome" name="nome" maxlength="150" required value="<?= h($c['nome'] ?? '') ?>">
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="whatsapp">WhatsApp</label>
    <input class="form-control" id="whatsapp" name="whatsapp" maxlength="30" inputmode="tel" required data-mascara-whatsapp placeholder="(11) 99999-8888" value="<?= h(isset($c['id']) && $c['id'] ? Telefone::formatar($c['whatsapp'] ?? '') : ($c['whatsapp'] ?? '')) ?>">
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="email">E-mail</label>
    <input type="email" class="form-control" id="email" name="email" maxlength="190" value="<?= h($c['email'] ?? '') ?>">
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label" for="aniversario">Aniversário</label>
    <input type="date" class="form-control" id="aniversario" name="aniversario" value="<?= h($c['aniversario'] ?? '') ?>">
  </div>
  <div class="col-6 col-md-3">
    <label class="form-label" for="cep">CEP</label>
    <input class="form-control" id="cep" name="cep" maxlength="9" inputmode="numeric" data-viacep value="<?= h($c['cep'] ?? '') ?>" aria-describedby="cepAjuda">
    <div class="form-text" id="cepAjuda">Preenche o endereço sozinho.</div>
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="endereco">Endereço</label>
    <input class="form-control" id="endereco" name="endereco" maxlength="255" value="<?= h($c['endereco'] ?? '') ?>">
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="bairro">Bairro</label>
    <input class="form-control" id="bairro" name="bairro" maxlength="100" value="<?= h($c['bairro'] ?? '') ?>">
  </div>
  <div class="col-8 col-md-4">
    <label class="form-label" for="cidadeContato">Cidade</label>
    <input class="form-control" id="cidadeContato" name="cidade" maxlength="100" value="<?= h($c['cidade'] ?? '') ?>">
  </div>
  <div class="col-4 col-md-2">
    <label class="form-label" for="uf">UF</label>
    <input class="form-control text-uppercase" id="uf" name="uf" maxlength="2" value="<?= h($c['uf'] ?? '') ?>">
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="consentimento_origem">Como autorizou o contato (LGPD)</label>
    <input class="form-control" id="consentimento_origem" name="consentimento_origem" maxlength="120" placeholder="Ex.: chamou no WhatsApp pelo anúncio" value="<?= h($c['consentimento_origem'] ?? '') ?>">
  </div>
  <div class="col-12">
    <label class="form-label" for="observacoes">Observações</label>
    <textarea class="form-control" id="observacoes" name="observacoes" rows="3" maxlength="5000"><?= h($c['observacoes'] ?? '') ?></textarea>
  </div>
  <div class="col-12">
    <div class="form-check form-switch">
      <input class="form-check-input" type="checkbox" role="switch" id="cliente_recorrente" name="cliente_recorrente" value="1"<?= !empty($c['cliente_recorrente']) ? ' checked' : '' ?>>
      <label class="form-check-label" for="cliente_recorrente">Cliente recorrente</label>
    </div>
  </div>
</div>

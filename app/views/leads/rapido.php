<?php
// Lote 1 (1.2): cadastro rápido no celular. $antigos (o que foi digitado antes de um erro)
?>
<div class="row justify-content-center">
  <div class="col-12 col-md-8 col-lg-6">
    <form method="post" action="<?= h(url('/leads/rapido')) ?>" class="card card-body" autocomplete="off">
      <?= Csrf::campo() ?>
      <p class="text-body-secondary small mb-3">Nome, WhatsApp e a 1ª mensagem do cliente. Pela mensagem, o CRM reconhece a campanha do anúncio (frase inicial) e marca a origem.</p>
      <div class="mb-3">
        <label class="form-label" for="lrNome">Nome do cliente</label>
        <input class="form-control form-control-lg" id="lrNome" name="nome" maxlength="150" required autofocus value="<?= h((string) ($antigos['nome'] ?? '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label" for="lrWhats">WhatsApp com DDD</label>
        <input class="form-control form-control-lg" id="lrWhats" name="whatsapp" type="tel" inputmode="tel" maxlength="30" required placeholder="(51) 99999-8888" value="<?= h((string) ($antigos['whatsapp'] ?? '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label" for="lrMsg">Cole a 1ª mensagem do cliente</label>
        <textarea class="form-control" id="lrMsg" name="mensagem" rows="4" maxlength="2000" aria-describedby="lrMsgAjuda"><?= h((string) ($antigos['mensagem'] ?? '')) ?></textarea>
        <div class="form-text" id="lrMsgAjuda">Opcional. Copie no WhatsApp a primeira mensagem que o cliente mandou e cole aqui.</div>
      </div>
      <button class="btn btn-primary btn-lg w-100" type="submit"><i class="bi bi-person-plus" aria-hidden="true"></i> Criar lead</button>
    </form>
  </div>
</div>

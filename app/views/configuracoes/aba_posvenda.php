<?php
// Etapa 9: Configurações > Pós-venda (só gestor). $linkGoogle
?>
<form method="post" action="<?= h(url('/configuracoes/posvenda/salvar')) ?>" class="card">
  <?= Csrf::campo() ?>
  <div class="card-body">
    <h2 class="h5">Avaliação no Google</h2>
    <p class="text-body-secondary small">Quando um pedido é marcado como <strong>Montado</strong>, o CRM cria a tarefa "Pedir avaliação no Google" com este link. O link também aparece na ficha do pedido, com o botão <strong>Copiar link</strong>.</p>
    <div class="mb-3">
      <label class="form-label" for="posvenda_link_google">Link de avaliação do Google</label>
      <input type="url" class="form-control" id="posvenda_link_google" name="posvenda_link_google" maxlength="500" inputmode="url" placeholder="https://" value="<?= h($linkGoogle) ?>" aria-describedby="linkGoogleAjuda">
      <div class="form-text" id="linkGoogleAjuda">Comece com https://. Deixe vazio para remover. As tarefas já criadas mantêm o link da época; a ficha do pedido mostra sempre o atual.</div>
    </div>
    <button class="btn btn-primary" type="submit">Salvar</button>
  </div>
</form>

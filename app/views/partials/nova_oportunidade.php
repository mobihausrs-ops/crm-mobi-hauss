<?php
// Modal rápido "Nova oportunidade" (abre de qualquer tela pelo botão do cabeçalho).
$funisAtivos = array_values(array_filter(FunilRepository::todos(), static fn($f) => (int) $f['ativo'] === 1));
$sugestao = OportunidadeService::funilSugeridoPorLinha();
?>
<div class="modal fade" id="modalNovaOportunidade" tabindex="-1" aria-labelledby="modalNovaOportunidadeTitulo" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form class="modal-content" method="post" action="<?= h(url('/oportunidades/criar')) ?>" id="formNovaOportunidade" data-sugestao-funil='<?= h(json_encode($sugestao)) ?>' novalidate>
      <?= Csrf::campo() ?>
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalNovaOportunidadeTitulo">Nova oportunidade</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert" tabindex="-1" data-erro></div>
        <div class="alert alert-warning d-none" role="alert" data-existe>
          Este WhatsApp já tem uma oportunidade em andamento. <a href="#" class="alert-link" data-abrir-existente>Abrir a ficha existente</a>
        </div>
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="noNome">Nome <span class="text-danger" aria-hidden="true">*</span></label>
            <input class="form-control" id="noNome" name="nome" maxlength="150" required>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="noWhatsapp">WhatsApp <span class="text-danger" aria-hidden="true">*</span></label>
            <input class="form-control" id="noWhatsapp" name="whatsapp" maxlength="30" inputmode="tel" required data-mascara-whatsapp placeholder="(11) 99999-8888">
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="noLinha">Linha principal <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select" id="noLinha" name="linha_principal_id" required>
              <?php View::partial('opcoes', ['itens' => ListaRepository::doTipo('linha', true), 'sel' => '', 'vazio' => 'Escolha']); ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="noFunil">Funil <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select" id="noFunil" name="funil_id" required>
              <?php foreach ($funisAtivos as $f): ?>
              <option value="<?= (int) $f['id'] ?>"><?= h($f['nome']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="noOrigem">Origem <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select" id="noOrigem" name="origem_id" required>
              <?php View::partial('opcoes', ['itens' => ListaRepository::doTipo('origem', true), 'sel' => '', 'vazio' => 'Escolha']); ?>
            </select>
          </div>
        </div>
        <details class="mt-3">
          <summary class="link-alvo">Mais informações (opcional)</summary>
          <div class="row g-3 mt-1">
            <div class="col-12 col-md-4">
              <label class="form-label" for="noTipo">Tipo de produto</label>
              <select class="form-select" id="noTipo" name="tipo_produto_id">
                <?php View::partial('opcoes', ['itens' => ListaRepository::doTipo('tipo_produto', true), 'sel' => '', 'vazio' => 'Padrão do funil']); ?>
              </select>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="noCidade">Cidade</label>
              <input class="form-control" id="noCidade" name="cidade" maxlength="100">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="noSituacao">Situação do imóvel</label>
              <select class="form-select" id="noSituacao" name="situacao_imovel_id">
                <?php View::partial('opcoes', ['itens' => ListaRepository::doTipo('situacao_imovel', true), 'sel' => '', 'vazio' => 'Não informado']); ?>
              </select>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="noPrazo">Prazo previsto</label>
              <input type="date" class="form-control" id="noPrazo" name="prazo_previsto">
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label" for="noFaixa">Faixa de orçamento</label>
              <select class="form-select" id="noFaixa" name="faixa_orcamento_id">
                <?php View::partial('opcoes', ['itens' => ListaRepository::doTipo('faixa_orcamento', true), 'sel' => '', 'vazio' => 'Não informado']); ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label" for="noObs">Observação</label>
              <textarea class="form-control" id="noObs" name="observacao" rows="2" maxlength="5000"></textarea>
            </div>
          </div>
        </details>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Criar oportunidade</button>
      </div>
    </form>
  </div>
</div>

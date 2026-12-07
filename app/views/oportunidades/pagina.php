<div class="row"><div class="col-12 col-xl-8">
  <div class="card"><div class="card-body" id="fichaPagina">
    <?= View::capturar('oportunidades/ficha', get_defined_vars()) ?>
  </div></div>
</div></div>
<?php View::partial('modal_mover', ['motivos' => [
    'motivo_perda' => ListaRepository::doTipo('motivo_perda', true),
    'motivo_nao_qualificado' => ListaRepository::doTipo('motivo_nao_qualificado', true),
    'motivo_cancelamento' => ListaRepository::doTipo('motivo_cancelamento', true),
]]); ?>

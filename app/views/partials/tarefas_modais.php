<?php
// Modais globais: criar/editar tarefa e o atalho depois de concluir um follow-up.
?>
<div class="modal fade" id="modalTarefa" tabindex="-1" aria-labelledby="modalTarefaTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" method="post" action="<?= h(url('/tarefas/salvar')) ?>" id="formTarefa" novalidate>
      <?= Csrf::campo() ?>
      <input type="hidden" name="id" value="">
      <input type="hidden" name="oportunidade_id" value="">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalTarefaTitulo">Nova tarefa</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert" tabindex="-1" data-erro></div>
        <div class="mb-3" data-bloco-oportunidade>
          <span class="form-label d-block mb-1">Oportunidade</span>
          <div class="d-flex align-items-center gap-2" data-oportunidade-escolhida>
            <span class="fw-semibold" data-oportunidade-nome></span>
            <button type="button" class="btn btn-link px-1" data-trocar-oportunidade>Trocar</button>
          </div>
          <div data-oportunidade-busca>
            <label class="form-label visually-hidden" for="tfBusca">Buscar oportunidade</label>
            <input class="form-control" id="tfBusca" maxlength="100" autocomplete="off" placeholder="Buscar cliente por nome ou telefone (opcional)" data-busca-url="<?= h(url('/oportunidades/buscar')) ?>">
            <div class="list-group mt-1" data-oportunidade-resultados aria-live="polite"></div>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="tfTitulo">Título <span class="text-danger" aria-hidden="true">*</span></label>
          <input class="form-control" id="tfTitulo" name="titulo" maxlength="200" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-12 col-sm-6">
            <label class="form-label" for="tfTipo">Tipo</label>
            <select class="form-select" id="tfTipo" name="tipo">
              <?php foreach (TarefaRepository::TIPOS as $v => $r): ?><option value="<?= h($v) ?>"><?= h($r) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="tfVence">Data e hora <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="datetime-local" class="form-control" id="tfVence" name="vence" required>
          </div>
        </div>
        <div>
          <label class="form-label" for="tfDescricao">Descrição (opcional)</label>
          <textarea class="form-control" id="tfDescricao" name="descricao" rows="2" maxlength="2000"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar tarefa</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="modalPosFollowup" tabindex="-1" aria-labelledby="modalPosFollowupTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" method="post" id="formPosFollowup" data-acao-base="<?= h(url('/oportunidades/')) ?>" novalidate>
      <?= Csrf::campo() ?>
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalPosFollowupTitulo">Follow-up concluído</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3" data-pos-texto></p>
        <div class="alert alert-danger d-none" role="alert" tabindex="-1" data-erro></div>
        <div class="mb-3">
          <label class="form-label" for="pfTipo">Tipo de contato</label>
          <select class="form-select" id="pfTipo" name="tipo_id"><?php View::partial('opcoes', ['itens' => ListaRepository::doTipo('tipo_anotacao', true), 'sel' => '', 'vazio' => null]); ?></select>
        </div>
        <div class="mb-3">
          <label class="form-label" for="pfTexto">Registrar anotação</label>
          <textarea class="form-control" id="pfTexto" name="texto" rows="3" maxlength="5000" placeholder="O que o cliente respondeu?"></textarea>
        </div>
        <div>
          <label class="form-label" for="pfProximo">Agendar próximo follow-up (opcional)</label>
          <input type="datetime-local" class="form-control" id="pfProximo" name="proximo_followup">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Agora não</button>
        <button type="submit" class="btn btn-primary">Registrar</button>
      </div>
    </form>
  </div>
</div>

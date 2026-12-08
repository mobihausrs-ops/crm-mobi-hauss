<?php
// Etapa 9: modal global de compromisso (agenda, ficha, Kanban e pedido). Aberto por [data-novo-compromisso] ou
// [data-editar-compromisso] (agenda.js). Envio por fetch; conflito de horário volta com "Agendar mesmo assim".
$responsaveisModal = CompromissoRepository::responsaveis();
?>
<div class="modal fade" id="modalCompromisso" tabindex="-1" aria-labelledby="modalCompromissoTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" method="post" action="<?= h(url('/agenda/salvar')) ?>" id="formCompromisso" novalidate>
      <?= Csrf::campo() ?>
      <input type="hidden" name="id" value="">
      <input type="hidden" name="oportunidade_id" value="">
      <input type="hidden" name="pedido_id" value="">
      <input type="hidden" name="assistencia_id" value="">
      <input type="hidden" name="confirmar" value="">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalCompromissoTitulo">Novo compromisso</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert" tabindex="-1" data-erro></div>
        <div class="alert alert-warning d-none" role="alert" tabindex="-1" data-conflito>
          <p class="mb-2" data-conflito-texto></p>
          <button type="button" class="btn btn-warning" data-agendar-mesmo-assim>Agendar mesmo assim</button>
        </div>
        <div class="mb-3" data-bloco-oportunidade>
          <span class="form-label d-block mb-1">Cliente (oportunidade)</span>
          <div class="d-flex align-items-center gap-2" data-oportunidade-escolhida>
            <span class="fw-semibold" data-oportunidade-nome></span>
            <button type="button" class="btn btn-link px-1" data-trocar-oportunidade>Trocar</button>
          </div>
          <div data-oportunidade-busca>
            <label class="form-label visually-hidden" for="cpBusca">Buscar oportunidade</label>
            <input class="form-control" id="cpBusca" maxlength="100" autocomplete="off" placeholder="Buscar cliente por nome ou telefone (opcional)" data-busca-url="<?= h(url('/oportunidades/buscar')) ?>">
            <div class="list-group mt-1" data-oportunidade-resultados aria-live="polite"></div>
          </div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-12 col-sm-6">
            <label class="form-label" for="cpTipo">Tipo <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select" id="cpTipo" name="tipo" required>
              <?php foreach (CompromissoRepository::TIPOS as $v => $r): ?><option value="<?= h($v) ?>"><?= h($r) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="cpResponsavel">Responsável</label>
            <select class="form-select" id="cpResponsavel" name="responsavel">
              <option value="">Vendedor do lead (ou eu)</option>
              <?php foreach ($responsaveisModal as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['nome']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="cpInicio">Início <span class="text-danger" aria-hidden="true">*</span></label>
            <input type="datetime-local" class="form-control" id="cpInicio" name="inicio" required>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="cpFim">Fim</label>
            <input type="datetime-local" class="form-control" id="cpFim" name="fim" aria-describedby="cpFimAjuda">
            <div class="form-text" id="cpFimAjuda">Vazio = 1 hora depois do início.</div>
          </div>
          <div class="col-12 d-none" data-bloco-status>
            <label class="form-label" for="cpStatus">Situação</label>
            <select class="form-select" id="cpStatus" name="status">
              <?php foreach (CompromissoRepository::STATUS as $v => $r): ?><option value="<?= h($v) ?>"><?= h($r) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="cpEndereco">Endereço</label>
          <input class="form-control" id="cpEndereco" name="endereco" maxlength="255" aria-describedby="cpEnderecoAjuda">
          <div class="form-text" id="cpEnderecoAjuda">Vazio = endereço do contato (se houver).</div>
        </div>
        <div>
          <label class="form-label" for="cpObs">Observação (opcional)</label>
          <textarea class="form-control" id="cpObs" name="observacao" rows="2" maxlength="2000"></textarea>
        </div>
        <p class="small text-body-secondary mt-3 mb-0">Com cliente, o CRM cria a tarefa de confirmar pelo celular 1 dia antes (às 9h).</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar compromisso</button>
      </div>
    </form>
  </div>
</div>

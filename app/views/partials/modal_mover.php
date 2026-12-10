<?php
// Modal das regras ao mudar de etapa (orçamento, venda, perda, não qualificado, cancelamento).
// Espera: $motivos = ['motivo_perda' => [...], 'motivo_nao_qualificado' => [...], 'motivo_cancelamento' => [...]]
?>
<div class="modal fade" id="modalMover" tabindex="-1" aria-labelledby="modalMoverTitulo" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" id="formMover" novalidate>
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalMoverTitulo">Mudar de etapa</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cancelar"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3" data-mover-texto></p>
        <div class="alert alert-danger d-none" role="alert" data-erro></div>

        <div class="mb-3 d-none" data-campo="valor_orcamento">
          <label class="form-label" for="mvOrcamento">Valor do orçamento (R$)</label>
          <input class="form-control" id="mvOrcamento" name="valor_orcamento" inputmode="decimal" maxlength="20" placeholder="0,00" aria-describedby="mvOrcAjuda">
          <div class="form-text" id="mvOrcAjuda">Registra a proposta como enviada hoje.</div>
        </div>

        <div class="row g-2 mb-3 d-none" data-campo="data_venda">
          <div class="col-6">
            <label class="form-label" for="mvDataVenda">Data da venda</label>
            <input type="date" class="form-control" id="mvDataVenda" name="data_venda">
          </div>
          <div class="col-6" data-campo="valor_venda">
            <label class="form-label" for="mvValorVenda">Valor da venda (R$)</label>
            <input class="form-control" id="mvValorVenda" name="valor_venda" inputmode="decimal" maxlength="20" placeholder="0,00">
          </div>
          <div class="col-12 small text-body-secondary d-none" data-aviso-ambientes>Com ambientes cadastrados, o valor da venda é a soma dos ambientes.</div>
          <div class="col-12">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="mvPresencial" name="venda_presencial" value="1">
              <label class="form-check-label" for="mvPresencial">Venda feita na loja (presencial)</label>
            </div>
          </div>
        </div>

        <div class="mb-3 d-none" data-campo="data_cancelamento">
          <label class="form-label" for="mvDataCanc">Data do cancelamento</label>
          <input type="date" class="form-control" id="mvDataCanc" name="data_cancelamento">
        </div>

        <div class="mb-3 d-none" data-campo="motivo_id">
          <label class="form-label" for="mvMotivo">Motivo</label>
          <select class="form-select" id="mvMotivo" name="motivo_id"></select>
          <?php $adiouId = CicloLongo::motivoAdiouId(); /* Lote 2 (2.3) */ ?>
          <?php foreach ($motivos as $tipo => $itens): ?>
          <template data-motivos="<?= h($tipo) ?>">
            <option value="">Escolha o motivo</option>
            <?php foreach ($itens as $m): ?><option value="<?= (int) $m['id'] ?>" data-outro="<?= mb_strtolower($m['valor']) === 'outro' ? '1' : '0' ?>"<?= $tipo === 'motivo_perda' && (int) $m['id'] === $adiouId ? ' data-adiou="1"' : '' ?>><?= h($m['valor']) ?></option><?php endforeach; ?>
          </template>
          <?php endforeach; ?>
        </div>

        <div class="mb-3 d-none" data-campo="data_retorno">
          <label class="form-label" for="mvRetorno">Data de retorno</label>
          <input type="date" class="form-control" id="mvRetorno" name="data_retorno" aria-describedby="mvRetornoAjuda">
          <div class="form-text" id="mvRetornoAjuda">Lead adiado: vira a tarefa "Retomar contato" nesse dia e aparece em Leads mornos.</div>
        </div>

        <div class="mb-3 d-none" data-campo="motivo_obs">
          <label class="form-label" for="mvObs">Descreva o motivo</label>
          <input class="form-control" id="mvObs" name="motivo_obs" maxlength="255">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Confirmar</button>
      </div>
    </form>
  </div>
</div>

<!-- Etapa 9 (ajuste): aviso antes de desfazer a venda com o pedido Em produção ou Pronto. O servidor só desfaz com a
     confirmação (responde 409 com a mensagem); o texto vem dele. -->
<div class="modal fade" id="modalDesfazerVenda" tabindex="-1" aria-labelledby="modalDesfazerTitulo" aria-describedby="modalDesfazerTexto" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalDesfazerTitulo">Desfazer a venda?</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Voltar sem desfazer a venda"></button>
      </div>
      <div class="modal-body" id="modalDesfazerTexto">
        <div class="alert alert-warning d-flex gap-2 mb-3">
          <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
          <p class="mb-0" data-desfazer-texto></p>
        </div>
        <p class="mb-0 small">Os compromissos que já aconteceram ficam como estão. Se a venda voltar depois, o pedido é reativado, mas os compromissos cancelados não voltam sozinhos: será preciso agendar de novo.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" data-desfazer-voltar>Voltar sem desfazer</button>
        <button type="button" class="btn btn-danger" data-desfazer-confirmar>Sim, desfazer a venda</button>
      </div>
    </div>
  </div>
</div>

<!-- Correção da venda fechada (decisão da usuária): "Reabrir venda" na ficha, só gestor. O modal é a confirmação: mostra
     o status do pedido e quantos compromissos futuros serão cancelados; o servidor exige gestor, CSRF e confirmado = 1. -->
<div class="modal fade" id="modalReabrirVenda" tabindex="-1" aria-labelledby="modalReabrirTitulo" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" id="formReabrir" novalidate>
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalReabrirTitulo">Reabrir venda?</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Voltar sem reabrir a venda"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2" data-reabrir-nome></p>
        <div class="alert alert-warning d-flex gap-2 mb-3">
          <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
          <p class="mb-0" data-reabrir-texto></p>
        </div>
        <div class="alert alert-danger d-none" role="alert" data-erro></div>
        <div class="mb-3">
          <label class="form-label" for="rbEtapa">Voltar para a etapa</label>
          <select class="form-select" id="rbEtapa" name="etapa_id" required></select>
        </div>
        <div class="mb-3 d-none" data-rb-campo="valor_orcamento">
          <label class="form-label" for="rbOrcamento">Valor do orçamento (R$)</label>
          <input class="form-control" id="rbOrcamento" name="valor_orcamento" inputmode="decimal" maxlength="20" placeholder="0,00">
        </div>
        <div class="mb-3 d-none" data-rb-campo="motivo_obs">
          <label class="form-label" for="rbObs">Motivo da mudança de etapa</label>
          <input class="form-control" id="rbObs" name="motivo_obs" maxlength="255">
        </div>
        <p class="mb-0 small">A data e o valor da venda são apagados. Os compromissos que já aconteceram ficam como estão. A venda já enviada à Meta (API de Conversões) não é reenviada nem duplicada, nem se a venda for fechada de novo. Fica registrado na linha do tempo e na auditoria.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" data-reabrir-voltar>Voltar sem reabrir</button>
        <button type="submit" class="btn btn-danger">Sim, reabrir a venda</button>
      </div>
    </form>
  </div>
</div>

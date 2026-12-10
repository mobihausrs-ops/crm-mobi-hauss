<?php
// Lote 2 (2.1): documento da proposta para imprimir ou "Salvar como PDF" (impressão do navegador, sem biblioteca).
?>
<div class="barra-doc no-print">
  <a class="btn btn-outline-secondary" href="<?= h($voltar) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar</a>
  <button type="button" class="btn btn-primary" data-imprimir><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Salvar como PDF</button>
  <span class="small text-body-secondary d-none d-md-inline">Na janela de impressão, escolha "Salvar como PDF" como destino.</span>
</div>
<?php if (DescontoAprovacao::bloqueada($p)): ?>
<div class="alert alert-warning doc-aviso no-print" role="status">Rascunho: o desconto desta proposta <?= $p['aprovacao_status'] === 'pendente' ? 'aguarda a aprovação do gestor' : 'foi recusado pelo gestor' ?>. Não envie ao cliente.</div>
<?php endif; ?>
<?= View::capturar('propostas/_documento', compact('p', 'clienteNome', 'ambientesDoc', 'empresa', 'logo', 'imagens', 'percentual')) ?>

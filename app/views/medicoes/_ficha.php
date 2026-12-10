<?php
// Lote 4 (4.1): fichas de medição da oportunidade (aba Agenda da ficha). Espera $opId (já no escopo da ficha).
if (!EquipesMontagem::disponivel()) {
    return;
}
$medicoes = Medicoes::daOportunidade((int) $opId);
?>
<div class="d-flex flex-wrap align-items-center gap-2 mt-3 mb-1">
  <h3 class="h6 mb-0 flex-grow-1">Fichas de medição</h3>
  <form method="post" action="<?= h(url('/medicoes/criar')) ?>">
    <?= Csrf::campo() ?><input type="hidden" name="oportunidade_id" value="<?= (int) $opId ?>">
    <button class="btn btn-outline-primary" type="submit"><i class="bi bi-rulers" aria-hidden="true"></i> Nova ficha de medição</button>
  </form>
</div>
<?php if (!$medicoes): ?>
<p class="small text-body-secondary">Nenhuma ficha. Ela também abre pelo botão "Ficha de medição" do compromisso de medição.</p>
<?php else: ?>
<ul class="list-unstyled mb-0">
  <?php foreach ($medicoes as $md): ?>
  <li><a class="link-alvo" href="<?= h(url('/medicoes/' . (int) $md['id'])) ?>"><i class="bi bi-rulers me-1" aria-hidden="true"></i>Medição de <?= h(data_br($md['compromisso_inicio'] ?? $md['criado_em'], 'd/m/Y')) ?> · <?= (int) $md['ambientes'] ?> <?= (int) $md['ambientes'] === 1 ? 'ambiente' : 'ambientes' ?><?= $md['criado_por_nome'] ? ' · ' . h($md['criado_por_nome']) : '' ?></a></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

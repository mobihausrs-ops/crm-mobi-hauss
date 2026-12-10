<?php
// Lote 2 (2.4): propostas com desconto acima do limite aguardando o gestor. $lista, $limite
?>
<div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
  <h1 class="h4 mb-0">Aprovação de descontos</h1>
  <span class="text-body-secondary small">Limite sem aprovação: <?= h(DescontoAprovacao::pct($limite)) ?> (Configurações &gt; Padrões de venda)</span>
</div>
<?php if (!$lista): ?>
<div class="card"><div class="card-body text-body-secondary">Nenhuma proposta aguardando aprovação.</div></div>
<?php else: ?>
<ul class="list-group">
  <?php foreach ($lista as $l): $base = url('/oportunidades/' . (int) $l['oportunidade_id'] . '/propostas/' . (int) $l['id']); ?>
  <li class="list-group-item">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="flex-grow-1">
        <a class="fw-semibold link-alvo" href="<?= h($base) ?>"><?= h($l['cliente']) ?> · proposta v<?= (int) $l['versao'] ?></a>
        <div class="small text-body-secondary"><?= h($l['funil']) ?> · vendedor <?= h($l['vendedor'] ?? '—') ?> · pedido em <?= h(data_br($l['criado_em'])) ?></div>
        <div class="small">Valor <?= h(moeda($l['valor'])) ?> · desconto <strong><?= h(moeda($l['desconto'])) ?> (<?= h(DescontoAprovacao::pct((float) $l['desconto_percentual'])) ?>)</strong> · final <?= h(moeda($l['valor_final'])) ?></div>
      </div>
      <form method="post" action="<?= h($base . '/aprovar') ?>"><?= Csrf::campo() ?><input type="hidden" name="voltar" value="lista"><button class="btn btn-success" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Aprovar</button></form>
      <form method="post" action="<?= h($base . '/recusar') ?>" data-confirmar="Recusar o desconto? O vendedor precisará fazer uma nova versão."><?= Csrf::campo() ?><input type="hidden" name="voltar" value="lista"><button class="btn btn-outline-danger" type="submit"><i class="bi bi-x-lg" aria-hidden="true"></i> Recusar</button></form>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

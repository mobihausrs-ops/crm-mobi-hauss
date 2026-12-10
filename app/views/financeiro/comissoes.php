<?php
// Lote 3 (3.2): extrato mensal de comissões. $mes, $vendedor, $e (linhas, totais, porVendedor), $gestor,
// $percentual (centésimos; só para o vendedor), $vendedores (só gestor)
$t = $e['totais'];
$mesAnt = (new DateTimeImmutable($mes . '-01'))->modify('-1 month')->format('Y-m');
$mesSeg = (new DateTimeImmutable($mes . '-01'))->modify('+1 month')->format('Y-m');
$link = static fn(string $m): string => url('/comissoes?' . http_build_query(array_filter(['mes' => $m, 'vendedor' => $vendedor ?: null])));
$pendentes = array_filter($e['linhas'], static fn($l) => $l['status'] === 'pendente');
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <a class="btn btn-outline-secondary" href="<?= h($link($mesAnt)) ?>" aria-label="Mês anterior"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
  <div class="h5 mb-0">Competência <?= h(date('m/Y', strtotime($mes . '-01'))) ?></div>
  <a class="btn btn-outline-secondary" href="<?= h($link($mesSeg)) ?>" aria-label="Próximo mês"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
  <a class="btn btn-outline-secondary ms-auto" href="<?= h(url('/financeiro')) ?>"><i class="bi bi-cash-coin" aria-hidden="true"></i> Financeiro</a>
</div>
<?php if ($gestor): ?>
<form method="get" action="<?= h(url('/comissoes')) ?>" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="mes" value="<?= h($mes) ?>">
  <div class="col-8 col-md-4">
    <label class="form-label" for="comVend">Vendedor</label>
    <select class="form-select" id="comVend" name="vendedor">
      <option value="">Todos</option>
      <?php foreach ($vendedores as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $u['id'] === $vendedor ? ' selected' : '' ?>><?= h($u['nome']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-4 col-md-auto"><button class="btn btn-outline-primary w-100" type="submit">Filtrar</button></div>
</form>
<?php endif; ?>
<p class="small text-body-secondary">Comissão sobre o valor <strong>recebido</strong>: cada recebimento gera a comissão no mês em que o dinheiro entrou, com o percentual do vendedor naquele dia<?= $percentual !== null ? ' (o seu hoje: ' . h(str_replace('.', ',', Dinheiro::paraBanco($percentual))) . '%)' : ' (percentuais em Configurações &gt; Padrões de venda)' ?>. Recebimento estornado ou venda cancelada estornam a comissão pendente; se ela já tinha sido paga, entra um desconto no mês do estorno.</p>

<div class="row g-2 mb-3">
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Base recebida</div><div class="h5 mb-0"><?= h(Dinheiro::br($t['base'])) ?></div></div></div></div>
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">A pagar (pendente)</div><div class="h5 mb-0 text-warning-emphasis"><?= h(Dinheiro::br($t['pendente'])) ?></div></div></div></div>
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Paga</div><div class="h5 mb-0 text-success"><?= h(Dinheiro::br($t['paga'])) ?></div></div></div></div>
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Estornada</div><div class="h5 mb-0 text-body-secondary"><?= h(Dinheiro::br($t['estornada'])) ?></div></div></div></div>
</div>

<?php if ($gestor && count($e['porVendedor']) > 1): ?>
<div class="table-responsive mb-3">
  <table class="table table-sm mb-0">
    <thead><tr><th scope="col">Vendedor</th><th scope="col" class="text-end">Pendente</th><th scope="col" class="text-end">Paga</th></tr></thead>
    <tbody>
      <?php foreach ($e['porVendedor'] as $v): ?>
      <tr><th scope="row"><?= h($v['nome']) ?></th><td class="text-end"><?= h(Dinheiro::br($v['pendente'])) ?></td><td class="text-end"><?= h(Dinheiro::br($v['paga'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php if (!$e['linhas']): ?>
<div class="card"><div class="card-body text-body-secondary">Nenhuma comissão nesta competência.</div></div>
<?php else: ?>
<form method="post" action="<?= h(url('/comissoes/pagar')) ?>">
  <?= Csrf::campo() ?>
  <input type="hidden" name="mes" value="<?= h($mes) ?>">
  <input type="hidden" name="vendedor" value="<?= (int) $vendedor ?>">
  <ul class="list-group mb-3">
    <?php foreach ($e['linhas'] as $l): $id = (int) $l['id']; $pend = $l['status'] === 'pendente';
        $badge = ['pendente' => 'text-bg-warning', 'paga' => 'text-bg-success', 'estornada' => 'text-bg-secondary'][$l['status']] ?? 'text-bg-light'; ?>
    <li class="list-group-item">
      <div class="d-flex align-items-start gap-2">
        <?php if ($gestor && $pend): ?>
        <label class="alvo-caixa flex-shrink-0" for="com<?= $id ?>"><input class="form-check-input m-0 caixa-grande" type="checkbox" name="ids[]" value="<?= $id ?>" id="com<?= $id ?>" aria-label="Marcar comissão de <?= h($l['cliente']) ?> como paga"></label>
        <?php endif; ?>
        <div class="flex-grow-1 min-w-0">
          <a class="fw-semibold link-alvo" href="<?= h(url('/pedidos/' . (int) $l['pedido_id'])) ?>#financeiro"><?= h($l['cliente']) ?></a><?= $l['tipo'] === 'estorno' ? ' <span class="badge text-bg-danger">Desconto</span>' : '' ?>
          <div class="small text-body-secondary"><?= $l['tipo'] === 'estorno' ? 'Estorno do recebimento de ' . h(Dinheiro::br(-Dinheiro::doBanco($l['base']))) . ' de' : 'Recebido ' . h(Dinheiro::br(Dinheiro::doBanco($l['base']))) . ' em' ?> <?= h(date('d/m/Y', strtotime((string) $l['data_recebimento']))) ?> · <?= h(str_replace('.', ',', (string) $l['percentual'])) ?>%<?= $gestor ? ' · ' . h($l['vendedor'] ?? 'sem vendedor') : '' ?></div>
          <?php if ($l['status'] === 'paga'): ?><div class="small text-body-secondary">Paga em <?= h(data_br($l['paga_em'], 'd/m/Y')) ?><?= $l['paga_por_nome'] ? ' por ' . h($l['paga_por_nome']) : '' ?></div><?php endif; ?>
          <?php if ($l['estorno_motivo']): ?><div class="small text-body-secondary"><?= h($l['estorno_motivo']) ?></div><?php endif; ?>
        </div>
        <div class="text-end text-nowrap">
          <div class="fw-semibold"><?= h(Dinheiro::br(Dinheiro::doBanco($l['valor']))) ?></div>
          <span class="badge <?= $badge ?>"><?= h(Comissoes::STATUS[$l['status']] ?? $l['status']) ?></span>
        </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($gestor && $pendentes): ?>
  <button class="btn btn-success" type="submit"><i class="bi bi-check2-all" aria-hidden="true"></i> Marcar as escolhidas como pagas</button>
  <p class="small text-body-secondary mt-2">Marcar como paga só registra que você pagou a comissão; o CRM não faz pagamento.</p>
  <?php endif; ?>
</form>
<?php endif; ?>

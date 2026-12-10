<?php
// Lote 3 (3.1): tela Financeiro, no escopo do usuário. $filtro (vencer|atrasadas|recebidas), $mes, $vendedor, $linhas,
// $totais, $diasAviso, $vendedores (só gestor), $hoje
$abas = ['vencer' => 'A vencer', 'atrasadas' => 'Atrasadas', 'recebidas' => 'Recebidas no mês'];
$q = static fn(array $x): string => url('/financeiro?' . http_build_query(array_filter($x + ['f' => $filtro, 'mes' => $mes, 'vendedor' => $vendedor ?: null], static fn($v) => $v !== null && $v !== '')));
$limite = (new DateTimeImmutable($hoje))->modify('+' . (int) $diasAviso . ' days')->format('Y-m-d');
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <nav class="btn-group flex-wrap" aria-label="Filtro do financeiro">
    <?php foreach ($abas as $k => $r): ?>
    <a class="btn <?= $filtro === $k ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= h($q(['f' => $k])) ?>"<?= $filtro === $k ? ' aria-current="page"' : '' ?>><?= h($r) ?></a>
    <?php endforeach; ?>
  </nav>
  <a class="btn btn-outline-secondary" href="<?= h(url('/comissoes')) ?>"><i class="bi bi-percent" aria-hidden="true"></i> Comissões</a>
  <a class="btn btn-outline-secondary" href="<?= h(url('/painel/financeiro')) ?>"><i class="bi bi-bar-chart" aria-hidden="true"></i> Painel financeiro</a>
</div>

<div class="row g-2 mb-3">
  <div class="col-12 col-md-4"><a class="card h-100 text-decoration-none" href="<?= h($q(['f' => 'atrasadas'])) ?>"><div class="card-body"><div class="small text-body-secondary">Atrasado (<?= (int) $totais['n_atrasadas'] ?> parcela(s))</div><div class="h4 mb-0<?= $totais['atrasado'] > 0 ? ' text-danger' : '' ?>"><?= h(Dinheiro::br($totais['atrasado'])) ?></div></div></a></div>
  <div class="col-12 col-md-4"><a class="card h-100 text-decoration-none" href="<?= h($q(['f' => 'vencer'])) ?>"><div class="card-body"><div class="small text-body-secondary">Vence em até <?= (int) $diasAviso ?> dia(s) (<?= (int) $totais['n_vencer'] ?>)</div><div class="h4 mb-0"><?= h(Dinheiro::br($totais['vencer'])) ?></div></div></a></div>
  <div class="col-12 col-md-4"><a class="card h-100 text-decoration-none" href="<?= h($q(['f' => 'recebidas'])) ?>"><div class="card-body"><div class="small text-body-secondary">Recebido em <?= h(date('m/Y', strtotime($mes . '-01'))) ?></div><div class="h4 mb-0 text-success"><?= h(Dinheiro::br($totais['recebido_mes'])) ?></div></div></a></div>
</div>

<form method="get" action="<?= h(url('/financeiro')) ?>" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="f" value="<?= h($filtro) ?>">
  <div class="col-6 col-md-3">
    <label class="form-label" for="finMes">Mês (recebidas)</label>
    <input type="month" class="form-control" id="finMes" name="mes" value="<?= h($mes) ?>">
  </div>
  <?php if ($vendedores): ?>
  <div class="col-6 col-md-3">
    <label class="form-label" for="finVend">Vendedor</label>
    <select class="form-select" id="finVend" name="vendedor">
      <option value="">Todos</option>
      <?php foreach ($vendedores as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $u['id'] === $vendedor ? ' selected' : '' ?>><?= h($u['nome']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
  <div class="col-12 col-md-auto"><button class="btn btn-outline-primary w-100" type="submit">Filtrar</button></div>
</form>

<p class="small text-body-secondary">O CRM só registra o combinado e o recebido; não cobra e não envia mensagem. Parcela que vence em até <?= (int) $diasAviso ?> dia(s) ou atrasada vira tarefa para o vendedor (prazo em Configurações &gt; Padrões de venda).</p>
<?php if (!$linhas): ?>
<div class="card"><div class="card-body text-body-secondary">Nada <?= $filtro === 'recebidas' ? 'recebido neste mês' : ($filtro === 'atrasadas' ? 'atrasado' : 'a vencer') ?>.</div></div>
<?php else: ?>
<ul class="list-group">
  <?php foreach ($linhas as $l):
      $valor = Dinheiro::doBanco($l['valor']);
      $falta = $filtro === 'recebidas' ? $valor : $valor - Dinheiro::doBanco($l['recebido']); ?>
  <li class="list-group-item">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="flex-grow-1">
        <a class="fw-semibold link-alvo" href="<?= h(url('/pedidos/' . (int) $l['pedido_id'])) ?>#financeiro"><?= h($l['nome']) ?></a>
        <div class="small text-body-secondary"><?= $l['pedido_numero'] ? 'Pedido nº ' . h($l['pedido_numero']) : 'Pedido #' . (int) $l['pedido_id'] ?><?php if ($filtro !== 'recebidas'): ?> · <?= $l['tipo'] === 'entrada' ? 'Entrada' : 'Parcela ' . (int) $l['numero'] ?><?php endif; ?> · <?= h(Financeiro::FORMAS[$l['forma']] ?? $l['forma']) ?><?= $vendedores ? ' · ' . h($l['vendedor'] ?? 'sem vendedor') : '' ?></div>
      </div>
      <div class="text-sm-end">
        <div class="fw-semibold<?= $filtro === 'recebidas' && $l['estornado_em'] !== null ? ' text-decoration-line-through text-body-secondary' : '' ?>"><?= h(Dinheiro::br($falta)) ?></div>
        <div class="small<?= $filtro === 'atrasadas' ? ' text-danger fw-semibold' : ($filtro === 'vencer' && $l['data'] <= $limite ? ' text-warning-emphasis fw-semibold' : ' text-body-secondary') ?>">
          <?= $filtro === 'recebidas' ? 'Recebido em ' : 'Vence em ' ?><?= h(date('d/m/Y', strtotime((string) $l['data']))) ?><?= $filtro === 'recebidas' && $l['estornado_em'] !== null ? ' · estornado' : '' ?><?= $filtro !== 'recebidas' && $falta !== $valor ? ' · faltam de ' . h(Dinheiro::br($valor)) : '' ?>
        </div>
      </div>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
<?php if (count($linhas) >= 1000): ?><p class="small text-body-secondary mt-2">Mostrando as primeiras 1.000 linhas.</p><?php endif; ?>
<?php endif; ?>

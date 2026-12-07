<?php
$reais = array_filter($ganhos, static fn($g) => !(int) $g['is_teste']);
$somaGanhos = array_sum(array_map(static fn($g) => (float) $g['valor_venda'], $reais));
$qtdTestes = count($ganhos) - count($reais);
$nomesMes = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
[$ano, $m] = array_map('intval', explode('-', $mes));
$rotuloMes = $nomesMes[$m] . ' de ' . $ano;
$anterior = (new DateTimeImmutable($mes . '-01'))->modify('-1 month')->format('Y-m');
$proximo = (new DateTimeImmutable($mes . '-01'))->modify('+1 month')->format('Y-m');
$mesAtual = substr(Periodo::hojeLocal(), 0, 7);
?>
<?php View::partial('abas_leads', ['ativa' => 'finalizados']); ?>
<div class="d-flex flex-wrap align-items-end gap-2 mb-3">
  <a class="btn btn-outline-secondary" href="<?= h(url('/leads/finalizados?mes=' . $anterior)) ?>" aria-label="Mês anterior"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
  <form method="get" action="<?= h(url('/leads/finalizados')) ?>" class="d-flex align-items-end gap-2">
    <div>
      <label class="form-label small mb-1" for="mesFinalizados">Mês</label>
      <input type="month" class="form-control" id="mesFinalizados" name="mes" value="<?= h($mes) ?>" max="<?= h($mesAtual) ?>">
    </div>
    <button class="btn btn-primary" type="submit">Ver</button>
  </form>
  <?php if ($mes < $mesAtual): ?>
  <a class="btn btn-outline-secondary" href="<?= h(url('/leads/finalizados?mes=' . $proximo)) ?>" aria-label="Próximo mês"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
  <?php endif; ?>
  <h2 class="h5 mb-0 ms-md-2 pb-2">Finalizados em <?= h($rotuloMes) ?></h2>
</div>

<div class="row g-3">
  <section class="col-12 col-xl-6" aria-labelledby="tituloGanhos">
    <div class="card h-100">
      <div class="card-header bg-white">
        <h3 class="h6 mb-0" id="tituloGanhos"><i class="bi bi-trophy text-success" aria-hidden="true"></i> Ganhos: <?= count($reais) ?> · <?= h(moeda($somaGanhos)) ?></h3>
        <?php if ($qtdTestes): ?><div class="small text-body-secondary"><?= $qtdTestes ?> lead(s) de teste listado(s) abaixo, fora da soma.</div><?php endif; ?>
      </div>
      <?php if (!$ganhos): ?>
      <div class="card-body text-body-secondary">Nenhuma venda neste mês.</div>
      <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($ganhos as $g): ?>
        <li class="list-group-item">
          <a class="d-flex flex-wrap align-items-center gap-2 text-decoration-none text-reset link-linha" href="<?= h(url('/oportunidades/' . (int) $g['id'])) ?>">
            <span class="flex-grow-1">
              <span class="fw-semibold"><?= h($g['contato_nome']) ?></span>
              <?php if ((int) $g['is_teste']): ?><span class="badge text-bg-warning ms-1">Teste</span><?php endif; ?>
              <?php if ((int) $g['venda_presencial']): ?><span class="badge text-bg-success ms-1">Presencial</span><?php endif; ?>
              <span class="d-block small text-body-secondary"><?= h($g['funil']) ?><?= $g['linha'] ? ' · ' . h($g['linha']) : '' ?><?= $g['origem'] ? ' · ' . h($g['origem']) : '' ?></span>
            </span>
            <span class="text-end">
              <span class="fw-semibold d-block"><?= h(moeda($g['valor_venda'])) ?></span>
              <span class="small text-body-secondary"><?= h(date('d/m/Y', strtotime($g['data_venda']))) ?></span>
            </span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </section>

  <section class="col-12 col-xl-6" aria-labelledby="tituloPerdidos">
    <div class="card h-100">
      <div class="card-header bg-white">
        <h3 class="h6 mb-0" id="tituloPerdidos"><i class="bi bi-x-circle text-danger" aria-hidden="true"></i> Perdidos e não qualificados: <?= count($perdidos) ?></h3>
      </div>
      <?php if (!$perdidos): ?>
      <div class="card-body text-body-secondary">Nenhuma perda neste mês.</div>
      <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($perdidos as $p): ?>
        <li class="list-group-item">
          <a class="d-flex flex-wrap align-items-center gap-2 text-decoration-none text-reset link-linha" href="<?= h(url('/oportunidades/' . (int) $p['id'])) ?>">
            <span class="flex-grow-1">
              <span class="fw-semibold"><?= h($p['contato_nome']) ?></span>
              <?php if ((int) $p['is_teste']): ?><span class="badge text-bg-warning ms-1">Teste</span><?php endif; ?>
              <span class="badge <?= $p['etapa_tipo'] === 'perdido' ? 'text-bg-danger' : 'text-bg-secondary' ?> ms-1"><?= $p['etapa_tipo'] === 'perdido' ? 'Perdido' : 'Não qualificado' ?></span>
              <span class="d-block small text-body-secondary"><?= h($p['funil']) ?><?= $p['linha'] ? ' · ' . h($p['linha']) : '' ?></span>
              <span class="d-block small">Motivo: <?= h($p['motivo'] ?? '—') ?><?= $p['motivo_obs'] ? ' · ' . h($p['motivo_obs']) : '' ?></span>
            </span>
            <span class="small text-body-secondary"><?= h(data_br($p['fechado_em'], 'd/m/Y')) ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </section>
</div>

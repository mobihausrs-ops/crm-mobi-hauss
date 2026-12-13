<?php
// Lote 1 (1.3 e 1.5): conferência diária (Meta × CRM) e lead → visita por campanha. Só gestor.
$fmtPct = static fn(?float $p): string => $p === null ? '—' : (($p > 0 ? '+' : '') . number_format($p, 1, ',', '.') . '%');
$br = static fn(string $d): string => (new DateTimeImmutable($d))->format('d/m/Y');
?>
<section class="card mb-4" aria-labelledby="confTitulo">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
      <h2 class="h5 flex-grow-1 mb-0" id="confTitulo"><?= $dia === $ontem ? 'Ontem' : 'Dia' ?> (<?= h($br($dia)) ?>): conversas da Meta × leads no CRM, por campanha</h2>
      <form method="get" action="<?= h(url('/painel/conferencia')) ?>" class="d-flex gap-2 align-items-end">
        <div><label class="form-label small mb-1" for="confDia">Outro dia</label>
        <input type="date" class="form-control" id="confDia" name="dia" value="<?= h($dia) ?>" max="<?= h($hoje) ?>"></div>
        <input type="hidden" name="de" value="<?= h($de) ?>"><input type="hidden" name="ate" value="<?= h($ate) ?>">
        <button class="btn btn-outline-primary" type="submit">Ver</button>
      </form>
    </div>
    <p class="small text-body-secondary">Conversas iniciadas vêm dos números da Meta (lidos às 6h e revistos durante o dia). Leads são as oportunidades criadas no CRM no dia com campanha ou anúncio. Diferença acima de <?= (int) ConferenciaLeads::LIMITE_PCT ?>% fica em destaque: confira se algum lead não foi cadastrado ou ficou sem origem.</p>
    <?php if (!$conf['linhas']): ?>
    <p class="mb-0 text-body-secondary">Nenhuma conversa de anúncio nem lead com campanha neste dia.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Conversas da Meta e leads no CRM por campanha (role para os lados)">
      <table class="table table-sm align-middle mb-0">
        <caption class="visually-hidden">Conversas da Meta e leads no CRM por campanha</caption>
        <thead><tr><th scope="col">Campanha</th><th scope="col" class="text-end">Conversas (Meta)</th><th scope="col" class="text-end">Leads (CRM)</th><th scope="col" class="text-end">Diferença</th></tr></thead>
        <tbody>
          <?php foreach ($conf['linhas'] as $l): ?>
          <tr class="<?= $l['destaque'] ? 'linha-alerta-diferenca' : '' ?>">
            <td><?= h($l['nome']) ?><?= $l['destaque'] ? ' <span class="badge text-bg-warning">conferir</span>' : '' ?></td>
            <td class="text-end"><?= (int) $l['conversas'] ?></td>
            <td class="text-end"><?= (int) $l['leads'] ?></td>
            <td class="text-end"><?= h($fmtPct($l['pct'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="fw-semibold<?= $conf['total']['destaque'] ? ' linha-alerta-diferenca' : '' ?>"><td>Total</td><td class="text-end"><?= (int) $conf['total']['conversas'] ?></td><td class="text-end"><?= (int) $conf['total']['leads'] ?></td><td class="text-end"><?= h($fmtPct($conf['total']['pct'])) ?></td></tr></tfoot>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>

<section class="card mb-4" aria-labelledby="semOrigemTitulo">
  <div class="card-body">
    <h2 class="h5" id="semOrigemTitulo">Leads sem origem em <?= h($br($dia)) ?> <span class="badge <?= $conf['semOrigem'] ? 'text-bg-warning' : 'text-bg-secondary' ?>"><?= count($conf['semOrigem']) ?></span></h2>
    <p class="small text-body-secondary">Sem campanha, sem anúncio e com origem vazia ou "Outro". Abra a ficha e corrija a origem (ou a campanha, em "Origem do anúncio").</p>
    <?php if (!$conf['semOrigem']): ?>
    <p class="mb-0 text-body-secondary">Nenhum lead sem origem neste dia.</p>
    <?php else: ?>
    <ul class="list-group">
      <?php foreach ($conf['semOrigem'] as $s): ?>
      <li class="list-group-item d-flex flex-wrap gap-2 align-items-center">
        <a class="fw-semibold flex-grow-1" href="<?= h(url('/oportunidades/' . (int) $s['id'])) ?>"><?= h($s['nome']) ?></a>
        <span class="small text-body-secondary"><?= h(data_br($s['criado_em'], 'H:i')) ?> · <?= h($s['origem'] ?? 'sem origem') ?> · <?= h($s['vendedor'] ?? 'sem responsável') ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</section>

<section class="card" aria-labelledby="visitasTitulo">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
      <h2 class="h5 flex-grow-1 mb-0" id="visitasTitulo">Lead → visita ao showroom, por campanha</h2>
      <form method="get" action="<?= h(url('/painel/conferencia')) ?>" class="d-flex flex-wrap gap-2 align-items-end">
        <input type="hidden" name="dia" value="<?= h($dia) ?>">
        <div><label class="form-label small mb-1" for="visDe">De</label><input type="date" class="form-control" id="visDe" name="de" value="<?= h($de) ?>" max="<?= h($hoje) ?>"></div>
        <div><label class="form-label small mb-1" for="visAte">Até</label><input type="date" class="form-control" id="visAte" name="ate" value="<?= h($ate) ?>" max="<?= h($hoje) ?>"></div>
        <button class="btn btn-outline-primary" type="submit">Ver</button>
      </form>
    </div>
    <p class="small text-body-secondary">Leads criados de <?= h($br($de)) ?> a <?= h($br($ate)) ?> e quantos passaram pela etapa "Visita ao showroom" (funil Planejados).</p>
    <?php if (!$temVisita): ?>
    <div class="alert alert-warning py-2">Nenhuma etapa ativa marcada como visita ao showroom. Confira o funil Planejados em Configurações.</div>
    <?php endif; ?>
    <?php if (!$visitas): ?>
    <p class="mb-0 text-body-secondary">Nenhum lead no período.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Leads e visitas ao showroom por campanha (role para os lados)">
      <table class="table table-sm align-middle mb-0">
        <caption class="visually-hidden">Leads e visitas ao showroom por campanha</caption>
        <thead><tr><th scope="col">Campanha</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">Visitas</th><th scope="col" class="text-end">Lead → visita</th></tr></thead>
        <tbody>
          <?php foreach ($visitas as $v): ?>
          <tr><td><?= h($v['nome']) ?></td><td class="text-end"><?= (int) $v['leads'] ?></td><td class="text-end"><?= (int) $v['visitas'] ?></td>
            <td class="text-end"><?= $v['taxa'] === null ? '—' : h(number_format($v['taxa'], 1, ',', '.') . '%') ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>

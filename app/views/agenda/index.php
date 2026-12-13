<?php
// Etapa 9: agenda semanal e mensal. $vista, $data, $f, $ini, $fim, $gradeIni, $gradeFim, $anterior, $proximo, $porDia, $total, $responsaveis, $hoje
$diasSemana = ['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'];
$meses = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$qs = static function (array $extra) use ($vista, $data, $f): string {
    return h(url('/agenda?' . http_build_query(array_filter($extra + ['vista' => $vista, 'data' => $data, 'responsavel' => $f['responsavel'] ?: '', 'tipo' => $f['tipo'], 'cancelados' => $f['cancelados'] ? '1' : ''], static fn($v) => $v !== '' && $v !== null))));
};
$rotuloPeriodo = $vista === 'semana'
    ? $ini->format('d/m') . ' a ' . $fim->format('d/m/Y')
    : ucfirst($meses[(int) $ini->format('n')]) . ' de ' . $ini->format('Y');
$voltarAgenda = '/agenda?' . http_build_query(['vista' => $vista, 'data' => $data]);
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div class="btn-group" role="group" aria-label="Visualização">
    <a class="btn <?= $vista === 'semana' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= $qs(['vista' => 'semana']) ?>"<?= $vista === 'semana' ? ' aria-current="page"' : '' ?>>Semana</a>
    <a class="btn <?= $vista === 'mes' ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= $qs(['vista' => 'mes']) ?>"<?= $vista === 'mes' ? ' aria-current="page"' : '' ?>>Mês</a>
  </div>
  <div class="btn-group" role="group" aria-label="Navegar">
    <a class="btn btn-outline-secondary" href="<?= $qs(['data' => $anterior]) ?>" aria-label="<?= $vista === 'semana' ? 'Semana anterior' : 'Mês anterior' ?>" title="<?= $vista === 'semana' ? 'Semana anterior' : 'Mês anterior' ?>"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
    <a class="btn btn-outline-secondary" href="<?= $qs(['data' => $hoje]) ?>">Hoje</a>
    <a class="btn btn-outline-secondary" href="<?= $qs(['data' => $proximo]) ?>" aria-label="<?= $vista === 'semana' ? 'Próxima semana' : 'Próximo mês' ?>" title="<?= $vista === 'semana' ? 'Próxima semana' : 'Próximo mês' ?>"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
  </div>
  <h2 class="h5 mb-0 flex-grow-1" id="periodoAgenda"><?= h($rotuloPeriodo) ?></h2>
  <button class="btn btn-primary" type="button" data-novo-compromisso data-voltar="<?= h($voltarAgenda) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Novo compromisso</button>
</div>

<form method="get" action="<?= h(url('/agenda')) ?>" class="card card-body mb-3" role="search" aria-label="Filtros da agenda">
  <input type="hidden" name="vista" value="<?= h($vista) ?>">
  <input type="hidden" name="data" value="<?= h($data) ?>">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-sm-6 col-lg-4">
      <label class="form-label" for="agResp">Responsável</label>
      <select class="form-select" id="agResp" name="responsavel">
        <option value="">Todos</option>
        <?php foreach ($responsaveis as $u): ?><option value="<?= (int) $u['id'] ?>"<?= (int) $f['responsavel'] === (int) $u['id'] ? ' selected' : '' ?>><?= h($u['nome']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-sm-6 col-lg-4">
      <label class="form-label" for="agTipo">Tipo</label>
      <select class="form-select" id="agTipo" name="tipo">
        <option value="">Todos</option>
        <?php foreach (CompromissoRepository::TIPOS as $k => $rot): ?><option value="<?= h($k) ?>"<?= $f['tipo'] === $k ? ' selected' : '' ?>><?= h($rot) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?= View::capturar('equipes/_filtro_agenda') /* Lote 4 (4.2) */ ?>
    <div class="col-12 col-sm-6 col-lg-4">
      <div class="form-check form-switch alvo-44 mb-0">
        <input class="form-check-input" type="checkbox" role="switch" id="agCancelados" name="cancelados" value="1"<?= $f['cancelados'] ? ' checked' : '' ?>>
        <label class="form-check-label" for="agCancelados">Mostrar cancelados</label>
      </div>
    </div>
    <div class="col-12 col-lg-4 d-flex gap-2">
      <button class="btn btn-primary flex-grow-1" type="submit">Aplicar filtros</button>
      <a class="btn btn-outline-secondary" href="<?= h(url('/agenda?' . http_build_query(['vista' => $vista, 'data' => $data]))) ?>">Limpar</a>
    </div>
  </div>
</form>

<ul class="list-inline legenda-agenda small mb-3" aria-label="Legenda dos tipos">
  <?php foreach (CompromissoRepository::TIPOS as $k => $rot): ?><li class="list-inline-item"><span class="badge selo-tipo tipo-<?= h($k) ?>"><?= h($rot) ?></span></li><?php endforeach; ?>
</ul>

<?php if ($total === 0): ?>
<div class="alert alert-light border d-flex flex-wrap align-items-center gap-2" role="status">
  <span class="flex-grow-1">Nenhum compromisso <?= $vista === 'semana' ? 'nesta semana' : 'neste mês' ?><?= $f['responsavel'] || $f['tipo'] || $f['cancelados'] ? ' com estes filtros' : '' ?>.</span>
  <button class="btn btn-outline-primary" type="button" data-novo-compromisso data-voltar="<?= h($voltarAgenda) ?>">Agendar o primeiro</button>
</div>
<?php endif; ?>

<?php if ($vista === 'semana'): ?>
<div class="agenda-semana" aria-labelledby="periodoAgenda">
  <?php for ($i = 0; $i < 7; $i++):
      $dia = $ini->modify("+$i days");
      $k = $dia->format('Y-m-d');
      $lista = $porDia[$k] ?? [];
  ?>
  <section class="agenda-dia<?= $k === $hoje ? ' agenda-hoje' : '' ?>" aria-labelledby="dia<?= h($k) ?>">
    <h3 class="h6 agenda-dia-titulo" id="dia<?= h($k) ?>"><?= h($diasSemana[$i]) ?>, <?= h($dia->format('d/m')) ?><?= $k === $hoje ? ' <span class="badge text-bg-primary">Hoje</span>' : '' ?></h3>
    <?php if (!$lista): ?>
    <p class="small text-body-secondary mb-0">Livre</p>
    <?php else: ?>
    <ul class="list-unstyled mb-0 lista-compromissos">
      <?php foreach ($lista as $c): echo View::capturar('agenda/item', ['c' => $c, 'voltar' => $voltarAgenda]); endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  <?php endfor; ?>
</div>
<?php else: ?>
<div class="agenda-mes d-none d-md-grid" aria-labelledby="periodoAgenda" role="table">
  <div class="agenda-mes-cabeca" role="row">
    <?php foreach ($diasSemana as $n): ?><div role="columnheader"><?= h(mb_substr($n, 0, 3)) ?></div><?php endforeach; ?>
  </div>
  <?php for ($dia = $gradeIni; $dia <= $gradeFim; $dia = $dia->modify('+7 days')): ?>
  <div class="agenda-mes-linha" role="row">
    <?php for ($i = 0; $i < 7; $i++):
        $d = $dia->modify("+$i days");
        $k = $d->format('Y-m-d');
        $lista = $porDia[$k] ?? [];
        $fora = $d->format('m') !== $ini->format('m');
    ?>
    <div class="agenda-mes-celula<?= $fora ? ' fora-do-mes' : '' ?><?= $k === $hoje ? ' agenda-hoje' : '' ?>" role="cell">
      <a class="agenda-mes-num" href="<?= $qs(['vista' => 'semana', 'data' => $k]) ?>" aria-label="<?= h((int) $d->format('j') . '/' . $d->format('m') . ': ' . count($lista) . (count($lista) === 1 ? ' compromisso' : ' compromissos') . '. Abrir a semana') ?>"><?= (int) $d->format('j') ?></a>
      <?php foreach (array_slice($lista, 0, 3) as $c): ?>
      <button type="button" class="agenda-mes-item tipo-<?= h($c['tipo']) ?><?= $c['status'] !== 'agendado' ? ' compromisso-' . h($c['status']) : '' ?>"
        data-editar-compromisso='<?= h(json_encode([
            'id' => (int) $c['id'], 'tipo' => $c['tipo'], 'inicio' => data_br($c['inicio'], 'Y-m-d\TH:i'), 'fim' => $c['fim'] ? data_br($c['fim'], 'Y-m-d\TH:i') : '',
            'responsavel' => $c['responsavel'] !== null ? (int) $c['responsavel'] : '', 'endereco' => (string) $c['endereco'], 'observacao' => (string) $c['observacao'],
            'status' => $c['status'], 'oportunidade_id' => $c['oportunidade_id'] !== null ? (int) $c['oportunidade_id'] : null, 'nome' => (string) ($c['contato_nome'] ?? ''),
        ], JSON_UNESCAPED_UNICODE)) ?>' data-voltar="<?= h($voltarAgenda) ?>">
        <span class="text-nowrap"><?= h(data_br($c['inicio'], 'H:i')) ?></span> <?= h(CompromissoRepository::TIPOS[$c['tipo']] ?? '') ?><?= $c['contato_nome'] ? ' · ' . h($c['contato_nome']) : '' ?><?= (int) $c['em_conflito'] ? ' <span class="visually-hidden">(conflito de horário)</span><i class="bi bi-exclamation-triangle-fill text-warning" aria-hidden="true"></i>' : '' ?>
      </button>
      <?php endforeach; ?>
      <?php if (count($lista) > 3): ?><a class="small agenda-mes-mais" href="<?= $qs(['vista' => 'semana', 'data' => $k]) ?>">+<?= count($lista) - 3 ?> na semana</a><?php endif; ?>
    </div>
    <?php endfor; ?>
  </div>
  <?php endfor; ?>
</div>
<?php // No celular o mês vira lista só com os dias que têm compromisso ?>
<div class="d-md-none">
  <?php $algum = false; for ($d = $ini; $d <= $fim; $d = $d->modify('+1 day')):
      $k = $d->format('Y-m-d');
      if (empty($porDia[$k])) { continue; }
      $algum = true;
  ?>
  <section class="agenda-dia<?= $k === $hoje ? ' agenda-hoje' : '' ?> mb-2" aria-labelledby="diam<?= h($k) ?>">
    <h3 class="h6 agenda-dia-titulo" id="diam<?= h($k) ?>"><?= h($diasSemana[(int) $d->format('N') - 1]) ?>, <?= h($d->format('d/m')) ?></h3>
    <ul class="list-unstyled mb-0 lista-compromissos">
      <?php foreach ($porDia[$k] as $c): echo View::capturar('agenda/item', ['c' => $c, 'voltar' => $voltarAgenda]); endforeach; ?>
    </ul>
  </section>
  <?php endfor; ?>
</div>
<?php endif; ?>

<ul class="nav nav-tabs abas-rolaveis mb-3">
  <?php foreach (TarefaRepository::ABAS as $chave => $rotulo):
      $n = $contadores[$chave] ?? null; ?>
  <li class="nav-item">
    <a class="nav-link<?= $aba === $chave ? ' active' : '' ?>" href="<?= h(url('/tarefas?' . http_build_query(array_filter(['aba' => $chave, 'tipo' => $tipo])))) ?>"<?= $aba === $chave ? ' aria-current="page"' : '' ?>>
      <?= h($rotulo) ?><?php if ($n !== null): ?> <span class="badge rounded-pill <?= $chave === 'atrasadas' && $n ? 'text-bg-danger' : 'text-bg-secondary' ?> ms-1"><?= (int) $n ?></span><?php endif; ?>
    </a>
  </li>
  <?php endforeach; ?>
</ul>

<div class="d-flex flex-wrap align-items-end gap-2 mb-3">
  <form method="get" action="<?= h(url('/tarefas')) ?>" class="d-flex align-items-end gap-2">
    <input type="hidden" name="aba" value="<?= h($aba) ?>">
    <div>
      <label class="form-label small mb-1" for="filtroTipo">Tipo</label>
      <select class="form-select" id="filtroTipo" name="tipo">
        <option value="">Todos</option>
        <?php foreach (TarefaRepository::TIPOS as $v => $r): ?><option value="<?= h($v) ?>"<?= $tipo === $v ? ' selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-outline-primary" type="submit">Filtrar</button>
  </form>
  <button class="btn btn-primary ms-auto" type="button" data-nova-tarefa><i class="bi bi-plus-lg" aria-hidden="true"></i> Nova tarefa</button>
</div>

<?php if (!$tarefas): ?>
<div class="card"><div class="card-body text-center text-body-secondary py-5">
  <?= match ($aba) {
      'atrasadas' => 'Nenhuma tarefa atrasada.',
      'hoje' => 'Nenhuma tarefa para o resto de hoje.',
      'semana' => 'Nenhuma tarefa nos próximos 7 dias.',
      default => 'Nenhuma tarefa concluída ainda.',
  } ?><?= $tipo !== '' ? ' (filtro: ' . h(TarefaRepository::TIPOS[$tipo]) . ')' : '' ?>
</div></div>
<?php else: ?>
<ul class="list-group lista-tarefas">
  <?php foreach ($tarefas as $t): echo View::capturar('tarefas/item', ['t' => $t]); endforeach; ?>
</ul>
<?php View::partial('paginacao', ['total' => $total, 'pagina' => $pagina, 'porPagina' => $porPagina, 'baseUrl' => url('/tarefas') . '?' . http_build_query(array_filter(['aba' => $aba, 'tipo' => $tipo])) . '&']); ?>
<?php endif; ?>

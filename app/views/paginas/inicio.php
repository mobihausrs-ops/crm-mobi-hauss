<?php $nome = (string) (Auth::usuario()['nome'] ?? ''); ?>
<p class="lead">Olá, <?= h(explode(' ', trim($nome))[0] ?? '') ?>.</p>
<div class="row g-3">
  <?php foreach ([['Tarefas hoje', 'bi-calendar-check', '/tarefas'], ['Atrasadas', 'bi-alarm', '/tarefas'], ['Leads sem atendimento', 'bi-exclamation-circle', '/conversas'], ['Paradas há muito tempo', 'bi-hourglass-split', '/kanban']] as [$rotulo, $icone, $link]): ?>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="card cartao-inicio h-100 text-decoration-none" href="<?= h(url($link)) ?>">
      <div class="card-body d-flex align-items-center gap-3">
        <i class="bi <?= h($icone) ?> fs-2 text-primary" aria-hidden="true"></i>
        <div>
          <div class="fs-3 fw-semibold">0</div>
          <div class="text-body-secondary"><?= h($rotulo) ?></div>
        </div>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>
<p class="text-body-secondary small mt-3 mb-0">Os números passam a ser calculados na Etapa 3 (tarefas e alertas).</p>

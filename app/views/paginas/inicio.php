<?php
$nome = (string) (Auth::usuario()['nome'] ?? '');
$a = Alertas::resumo();
$cartoes = [
    ['Tarefas hoje', 'bi-calendar-check', '/tarefas?aba=hoje', $a['hoje'], false],
    ['Atrasadas', 'bi-alarm', '/tarefas?aba=atrasadas', $a['atrasadas'], $a['atrasadas'] > 0],
    ['Leads sem atendimento', 'bi-exclamation-circle', '/leads?alerta=sem_atendimento', $a['sem_atendimento'], $a['sem_atendimento'] > 0],
    ['Paradas há muito tempo', 'bi-hourglass-split', '/leads?alerta=parada', $a['paradas'], false],
];
?>
<p class="lead">Olá, <?= h(explode(' ', trim($nome))[0] ?? '') ?>.</p>
<div class="row g-3">
  <?php foreach ($cartoes as [$rotulo, $icone, $link, $n, $vermelho]): ?>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="card cartao-inicio h-100 text-decoration-none<?= $vermelho ? ' border-danger' : '' ?>" href="<?= h(url($link)) ?>">
      <div class="card-body d-flex align-items-center gap-3">
        <i class="bi <?= h($icone) ?> fs-2 <?= $vermelho ? 'text-danger' : 'text-primary' ?>" aria-hidden="true"></i>
        <div>
          <div class="fs-3 fw-semibold<?= $vermelho ? ' text-danger' : '' ?>"><?= (int) $n ?></div>
          <div class="text-body-secondary"><?= h($rotulo) ?></div>
        </div>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

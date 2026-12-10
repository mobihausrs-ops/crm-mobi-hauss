<?php
// Lote 2 (2.3): leads mornos (adiados e em follow-up mensal), no escopo do usuário. $tipo, $leads, $hoje, $mensalAtivo
$abas = ['' => 'Todos', 'adiados' => 'Adiados', 'mensal' => 'Follow-up mensal'];
?>
<?php View::partial('abas_leads', ['ativa' => 'mornos']); ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div class="btn-group" role="group" aria-label="Filtrar leads mornos">
    <?php foreach ($abas as $k => $r): ?>
    <a class="btn <?= $tipo === $k ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= h(url('/leads/mornos' . ($k !== '' ? '?tipo=' . $k : ''))) ?>"<?= $tipo === $k ? ' aria-current="page"' : '' ?>><?= h($r) ?></a>
    <?php endforeach; ?>
  </div>
  <span class="small text-body-secondary"><?= count($leads) ?> lead(s)</span>
</div>
<p class="small text-body-secondary">Adiados: perdidos com o motivo "Adiou / ainda não é o momento" e a data de retorno. Follow-up mensal: orçamento enviado há mais de <?= CicloLongo::ultimoFollowup() ?> dias, com uma tarefa por mês até o prazo previsto (sem prazo: <?= CicloLongo::MESES_SEM_PRAZO ?> meses).<?= $mensalAtivo ? '' : ' O follow-up mensal está desligado em Configurações > Padrões de venda.' ?></p>
<?php if (!$leads): ?>
<div class="card"><div class="card-body text-body-secondary">Nenhum lead morno<?= $tipo !== '' ? ' neste filtro' : '' ?>.</div></div>
<?php else: ?>
<ul class="list-group">
  <?php foreach ($leads as $l): $atrasado = $l['proximo'] !== null && $l['proximo'] < $hoje; ?>
  <li class="list-group-item">
    <div class="d-flex flex-wrap align-items-center gap-2">
      <div class="flex-grow-1">
        <a class="fw-semibold link-alvo" href="<?= h(url('/oportunidades/' . (int) $l['id'])) ?>"><?= h($l['cliente']) ?></a>
        <div class="small text-body-secondary"><?= h($l['funil']) ?> · <?= h($l['etapa']) ?><?= Acesso::ehGestor() ? ' · ' . h($l['vendedor'] ?? 'sem vendedor') : '' ?><?= $l['valor_orcamento'] !== null ? ' · orçamento ' . h(moeda($l['valor_orcamento'])) : '' ?></div>
      </div>
      <div class="small text-sm-end">
        <?php if ($l['grupo'] === 'adiado'): ?>
        <span class="badge text-bg-info">Adiado</span>
        <div class="<?= $atrasado ? 'text-danger fw-semibold' : '' ?>">Retorno: <?= $l['retorno_em'] ? h(date('d/m/Y', strtotime((string) $l['retorno_em']))) : 'sem data' ?></div>
        <?php else: ?>
        <span class="badge text-bg-warning">Follow-up mensal</span>
        <div>Próximo: <?= h(date('d/m/Y', strtotime((string) $l['proximo']))) ?></div>
        <?php if ($l['prazo_previsto']): ?><div class="text-body-secondary">Prazo: <?= h(date('d/m/Y', strtotime((string) $l['prazo_previsto']))) ?></div><?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

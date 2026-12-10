<?php
// Lote 4 (4.3): montagens de hoje. $equipe (do montador; null para o gestor), $lista, $hoje
$montador = Auth::perfil() === 'montador';
?>
<p class="text-body-secondary mb-3"><?= h(date('d/m/Y', strtotime($hoje))) ?><?= $equipe ? ' · ' . h($equipe['nome']) : ($montador ? '' : ' · todas as equipes') ?></p>
<?php if ($montador && !$equipe): ?>
<div class="alert alert-warning" role="status">Você ainda não está em uma equipe de montagem. Peça ao gestor para incluir você em Equipes de montagem.</div>
<?php elseif (!$lista): ?>
<div class="alert alert-light border" role="status">Nenhuma montagem para hoje<?= $equipe ? ' na sua equipe' : '' ?>.</div>
<?php else: ?>
<ul class="list-unstyled d-grid gap-2">
  <?php foreach ($lista as $x): $feita = $x['concluida_em'] !== null; ?>
  <li>
    <a class="card card-body text-decoration-none text-body d-block" href="<?= h(url('/montagem/' . (int) $x['id'])) ?>">
      <div class="d-flex align-items-center gap-2">
        <span class="fw-semibold fs-5"><?= h(data_br($x['inicio'], 'H:i')) ?></span>
        <?php if ($feita): ?><span class="badge text-bg-success">Concluída</span><?php elseif ($x['status'] === 'realizado'): ?><span class="badge text-bg-secondary">Realizada</span><?php else: ?><span class="badge text-bg-primary">A fazer</span><?php endif; ?>
        <?php if (!empty($x['equipe_nome'])): ?><span class="badge text-bg-light border"><?= h($x['equipe_nome']) ?></span><?php endif; ?>
        <i class="bi bi-chevron-right ms-auto" aria-hidden="true"></i>
      </div>
      <div class="fw-semibold mt-1"><?= h($x['contato_nome'] ?? 'Sem cliente') ?></div>
      <?php if ($x['endereco']): ?><div class="small text-body-secondary"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= h($x['endereco']) ?></div><?php endif; ?>
    </a>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

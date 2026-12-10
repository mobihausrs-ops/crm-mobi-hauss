<?php
// Lote 4 (4.3): termo de entrega para imprimir ou "Salvar como PDF" (impressão do navegador, sem biblioteca).
// $c, $m, $ambientes, $checklist, $fotos, $equipe, $membros, $pedido, $montador, $assinatura, $empresa, $logo, $voltar
$nomeLoja = $empresa['empresa_nome'] !== '' ? $empresa['empresa_nome'] : 'Mobi Hauss';
$base = url('/montagem/' . (int) $c['id']);
?>
<style nonce="<?= h(Resposta::nonce()) ?>">
  .termo { max-width: 820px; margin: 0 auto; background: #fff; padding: 24px; }
  .termo h1 { font-size: 1.4rem; }
  .termo .fotos-termo { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; }
  .termo .fotos-termo img { width: 100%; aspect-ratio: 4/3; object-fit: cover; border: 1px solid #ccc; border-radius: 4px; }
  .termo .assinatura-img { max-width: 320px; width: 100%; border-bottom: 1px solid #333; }
  .termo .logo { max-height: 56px; max-width: 200px; }
  @media print { .termo { padding: 0; } .termo .fotos-termo { grid-template-columns: repeat(4, 1fr); } }
</style>
<div class="barra-doc no-print">
  <a class="btn btn-outline-secondary" href="<?= h($voltar) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar</a>
  <button type="button" class="btn btn-primary" data-imprimir><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Salvar como PDF</button>
  <span class="small text-body-secondary d-none d-md-inline">Na janela de impressão, escolha "Salvar como PDF" como destino.</span>
</div>
<article class="termo">
  <header class="d-flex align-items-center gap-3 border-bottom pb-2 mb-3">
    <?php if ($logo): ?><img class="logo" src="<?= h($logo) ?>" alt="<?= h($nomeLoja) ?>"><?php endif; ?>
    <div class="flex-grow-1">
      <div class="fw-semibold"><?= h($nomeLoja) ?></div>
      <div class="small text-body-secondary"><?= h(trim(implode(' · ', array_filter([$empresa['empresa_cnpj'] !== '' ? 'CNPJ ' . $empresa['empresa_cnpj'] : '', $empresa['empresa_whatsapp'], $empresa['empresa_email']])))) ?></div>
    </div>
  </header>
  <h1 class="mb-3">Termo de entrega da montagem</h1>
  <dl class="row mb-3">
    <dt class="col-4 col-sm-3">Cliente</dt><dd class="col-8 col-sm-9"><?= h($c['contato_nome'] ?? '—') ?></dd>
    <?php if ($c['endereco']): ?><dt class="col-4 col-sm-3">Endereço</dt><dd class="col-8 col-sm-9"><?= h($c['endereco']) ?></dd><?php endif; ?>
    <?php if ($pedido): ?><dt class="col-4 col-sm-3">Pedido</dt><dd class="col-8 col-sm-9"><?= $pedido['numero'] ? 'nº ' . h($pedido['numero']) : '#' . (int) $pedido['id'] ?></dd><?php endif; ?>
    <dt class="col-4 col-sm-3">Ambientes</dt><dd class="col-8 col-sm-9"><?= h(implode(', ', $ambientes)) ?></dd>
    <dt class="col-4 col-sm-3">Concluída em</dt><dd class="col-8 col-sm-9"><?= h(data_br($m['concluida_em'], 'd/m/Y \à\s H:i')) ?></dd>
    <dt class="col-4 col-sm-3">Equipe</dt><dd class="col-8 col-sm-9"><?= $equipe ? h($equipe['nome']) . ' (' . h(EquipesMontagem::TIPOS[$equipe['tipo']] ?? $equipe['tipo']) . ')' . ($membros ? ': ' . h(implode(', ', $membros)) : '') : '—' ?></dd>
    <dt class="col-4 col-sm-3">Montador</dt><dd class="col-8 col-sm-9"><?= h($montador !== '' ? $montador : '—') ?></dd>
  </dl>

  <h2 class="h6">Checklist</h2>
  <?php foreach ($checklist as $amb => $itens): ?>
  <div class="mb-2">
    <div class="fw-semibold"><?= h($amb) ?></div>
    <ul class="list-unstyled mb-0">
      <?php foreach ($itens as $item => $ok): ?>
      <li><?= $ok ? '<span aria-hidden="true">☑</span><span class="visually-hidden">Feito:</span>' : '<span aria-hidden="true">☐</span><span class="visually-hidden">Não marcado:</span>' ?> <?= h($item) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endforeach; ?>
  <?php if (!empty($m['observacao'])): ?><p class="mt-2"><strong>Observações:</strong> <?= nl2br(h($m['observacao'])) ?></p><?php endif; ?>

  <?php foreach (Montagens::MOMENTOS as $mom => $rot): $lista = array_values(array_filter($fotos, static fn($f) => $f['momento'] === $mom)); if (!$lista) { continue; } ?>
  <h2 class="h6 mt-3">Fotos · <?= h(mb_strtolower($rot)) ?></h2>
  <div class="fotos-termo">
    <?php foreach ($lista as $f): ?>
    <figure class="mb-0"><img src="<?= h($base . '/fotos/' . (int) $f['id']) ?>" alt="Foto <?= h(mb_strtolower($rot)) ?><?= $f['ambiente'] ? ' · ' . h($f['ambiente']) : '' ?>"><?php if ($f['ambiente']): ?><figcaption class="small"><?= h($f['ambiente']) ?></figcaption><?php endif; ?></figure>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>

  <p class="mt-4">Declaro que recebi a montagem dos móveis descritos acima, conferi o checklist e as fotos e estou de acordo.</p>
  <div class="mt-2">
    <?php if ($assinatura): ?><img class="assinatura-img" src="<?= h($assinatura) ?>" alt="Assinatura de <?= h($m['assinatura_nome']) ?>"><?php endif; ?>
    <div><?= h($m['assinatura_nome']) ?></div>
    <div class="small text-body-secondary">Assinado na tela em <?= h(data_br($m['concluida_em'], 'd/m/Y H:i')) ?></div>
  </div>
</article>

<?php
// Lote 4 (4.3): uma montagem no celular. $c (compromisso), $m (registro), $ambientes, $checklist, $fotos, $pode, $equipe
$id = (int) $c['id'];
$base = url('/montagem/' . $id);
$feita = $m['concluida_em'] !== null;
$editavel = $pode && !$feita;
$itens = $checklist ? array_keys(reset($checklist)) : [];
$tel = preg_replace('/\D/', '', (string) ($c['whatsapp'] ?? ''));
$fim = $c['fim'] ? data_br($c['fim'], 'H:i') : '';
$porMomento = ['antes' => [], 'depois' => []];
foreach ($fotos as $f) {
    $porMomento[$f['momento']][] = $f;
}
?>
<section class="card mb-3" aria-labelledby="tCliente">
  <div class="card-body">
    <h2 class="h5 mb-1" id="tCliente"><?= h($c['contato_nome'] ?? 'Sem cliente') ?></h2>
    <div class="mb-1"><i class="bi bi-clock" aria-hidden="true"></i> <?= h(data_br($c['inicio'], 'd/m H:i')) ?><?= $fim !== '' ? ' às ' . h($fim) : '' ?><?= $equipe ? ' · ' . h($equipe['nome']) : '' ?></div>
    <?php if ($c['endereco']): ?>
    <a class="btn btn-outline-primary alvo w-100 text-start mb-2" href="https://www.google.com/maps/search/?api=1&amp;query=<?= h(rawurlencode((string) $c['endereco'])) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= h($c['endereco']) ?></a>
    <?php endif; ?>
    <?php if ($tel !== ''): ?><a class="btn btn-outline-secondary alvo w-100 text-start mb-2" href="tel:+<?= h($tel) ?>"><i class="bi bi-telephone" aria-hidden="true"></i> Ligar para o cliente</a><?php endif; ?>
    <?php if ($c['observacao']): ?><div class="small texto-anotacao"><?= nl2br(h($c['observacao'])) ?></div><?php endif; ?>
    <div class="small text-body-secondary mt-1">Ambientes: <?= h(implode(', ', $ambientes)) ?></div>
  </div>
</section>

<?php if ($feita): ?>
<div class="alert alert-success d-flex flex-wrap align-items-center gap-2" role="status">
  <span class="flex-grow-1">Montagem concluída em <?= h(data_br($m['concluida_em'])) ?>, assinada por <?= h($m['assinatura_nome']) ?>.</span>
  <a class="btn btn-success alvo" href="<?= h($base . '/termo') ?>"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Termo de entrega</a>
</div>
<?php endif; ?>

<section class="card mb-3" aria-labelledby="tFotos">
  <div class="card-body">
    <h2 class="h6" id="tFotos"><i class="bi bi-camera" aria-hidden="true"></i> Fotos antes e depois</h2>
    <?php foreach (Montagens::MOMENTOS as $mom => $rot): ?>
    <h3 class="small fw-semibold mt-2 mb-1"><?= h($rot) ?> (<?= count($porMomento[$mom]) ?>)</h3>
    <?php if (!$porMomento[$mom]): ?><p class="small text-body-secondary mb-1">Nenhuma foto.</p><?php else: ?>
    <ul class="fotos-grade list-unstyled mb-1">
      <?php foreach ($porMomento[$mom] as $f): ?>
      <li>
        <a href="<?= h($base . '/fotos/' . (int) $f['id']) ?>" target="_blank" rel="noopener"><img src="<?= h($base . '/fotos/' . (int) $f['id']) ?>" alt="Foto <?= h(mb_strtolower($rot)) ?><?= $f['ambiente'] ? ' · ' . h($f['ambiente']) : '' ?>" loading="lazy"></a>
        <?php if ($f['ambiente']): ?><div class="small text-truncate"><?= h($f['ambiente']) ?></div><?php endif; ?>
        <?php if ($editavel): ?>
        <form method="post" action="<?= h($base . '/fotos/apagar') ?>">
          <?= Csrf::campo() ?><input type="hidden" name="foto_id" value="<?= (int) $f['id'] ?>">
          <button class="btn btn-link btn-sm text-danger p-0 alvo" type="submit" data-confirmar="Apagar esta foto?">Apagar</button>
        </form>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($editavel): ?>
    <form method="post" action="<?= h($base . '/fotos') ?>" enctype="multipart/form-data" class="border-top pt-2 mt-2" data-fotos-reduzir>
      <?= Csrf::campo() ?>
      <fieldset class="mb-2">
        <legend class="form-label fs-6 mb-1">A foto é de</legend>
        <div class="btn-group w-100" role="group">
          <input type="radio" class="btn-check" name="momento" id="momAntes" value="antes" checked>
          <label class="btn btn-outline-primary alvo" for="momAntes">Antes</label>
          <input type="radio" class="btn-check" name="momento" id="momDepois" value="depois">
          <label class="btn btn-outline-primary alvo" for="momDepois">Depois</label>
        </div>
      </fieldset>
      <div class="mb-2">
        <label class="form-label" for="fotoAmb">Ambiente</label>
        <select class="form-select alvo" id="fotoAmb" name="ambiente">
          <option value="">Geral</option>
          <?php foreach ($ambientes as $a): ?><option value="<?= h($a) ?>"><?= h($a) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="mb-2">
        <label class="form-label" for="fotoArq">Tirar ou escolher fotos</label>
        <input class="form-control alvo" type="file" id="fotoArq" name="fotos[]" accept="image/*" capture="environment" multiple required>
        <div class="form-text">JPG, PNG ou WebP, até <?= FotosObra::TAMANHO_MAX / 1048576 ?> MB cada. As fotos são reduzidas e os dados de localização são apagados.</div>
      </div>
      <button class="btn btn-primary alvo w-100" type="submit"><i class="bi bi-upload" aria-hidden="true"></i> Enviar fotos</button>
    </form>
    <?php endif; ?>
  </div>
</section>

<form method="post" action="<?= h($base . '/checklist') ?>" id="formMontagem" data-form-montagem>
  <?= Csrf::campo() ?><input type="hidden" name="marcados[x]" value="">
  <section class="card mb-3" aria-labelledby="tCheck">
    <div class="card-body check-grande">
      <h2 class="h6" id="tCheck"><i class="bi bi-list-check" aria-hidden="true"></i> Checklist por ambiente</h2>
      <?php if (!$itens): ?><p class="small text-body-secondary">Nenhum item no checklist. O gestor configura em Equipes de montagem.</p><?php endif; ?>
      <?php $ai = 0; foreach ($checklist as $amb => $marc): ?>
      <fieldset class="mb-3">
        <legend class="fs-6 fw-semibold mb-1"><?= h($amb) ?></legend>
        <?php $ii = 0; foreach ($marc as $item => $ok): $cid = 'ck' . $ai . '_' . $ii; ?>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="<?= $cid ?>" name="marcados[<?= $ai ?>][<?= $ii ?>]" value="1"<?= $ok ? ' checked' : '' ?><?= $editavel ? '' : ' disabled' ?>>
          <label class="form-check-label" for="<?= $cid ?>"><?= h($item) ?></label>
        </div>
        <?php $ii++; endforeach; ?>
      </fieldset>
      <?php $ai++; endforeach; ?>
      <label class="form-label" for="mObs">Observações da montagem</label>
      <textarea class="form-control" id="mObs" name="observacao" rows="3" maxlength="2000"<?= $editavel ? '' : ' readonly' ?>><?= h($m['observacao'] ?? '') ?></textarea>
      <?php if ($editavel): ?><button class="btn btn-outline-primary alvo w-100 mt-2" type="submit">Salvar checklist</button><?php endif; ?>
    </div>
  </section>

  <?php if ($editavel): ?>
  <section class="card mb-3" aria-labelledby="tAss">
    <div class="card-body">
      <h2 class="h6" id="tAss"><i class="bi bi-pen" aria-hidden="true"></i> Assinatura do cliente</h2>
      <p class="small text-body-secondary mb-2">Peça ao cliente para conferir o checklist e as fotos e assinar com o dedo no quadro.</p>
      <canvas class="quadro-assinatura" data-assinatura aria-label="Quadro para a assinatura do cliente" role="img"></canvas>
      <input type="hidden" name="assinatura" value="" data-assinatura-campo>
      <div class="d-flex gap-2 mt-2">
        <button class="btn btn-outline-secondary alvo" type="button" data-assinatura-limpar><i class="bi bi-eraser" aria-hidden="true"></i> Limpar</button>
        <span class="small text-body-secondary align-self-center" data-assinatura-status aria-live="polite">Quadro em branco.</span>
      </div>
      <label class="form-label mt-2" for="assNome">Nome de quem assinou</label>
      <input class="form-control alvo" id="assNome" name="assinatura_nome" maxlength="120" autocomplete="off" value="<?= h($c['contato_nome'] ?? '') ?>">
    </div>
  </section>
  <div class="barra-concluir">
    <div class="conteudo-montagem p-0">
      <button class="btn btn-success alvo w-100 fw-semibold" type="submit" formaction="<?= h($base . '/concluir') ?>" data-concluir data-confirmar="Concluir a montagem? Depois disso o checklist, as fotos e a assinatura não mudam mais."><i class="bi bi-check2-circle" aria-hidden="true"></i> Concluir e gerar termo de entrega</button>
    </div>
  </div>
  <?php endif; ?>
</form>

<?php
// Lote 4 (4.1): ficha de medição (celular primeiro). $m, $op, $contato, $ambientes, $ambientesVenda, $compromisso
$id = (int) $m['id'];
$base = url('/medicoes/' . $id);
$cm = static fn($v): string => $v === '' || $v === null ? '—' : str_replace('.', ',', (string) $v) . ' cm';
$linhaParede = static function (array $p = []): void { ?>
  <div class="border rounded p-2 mb-2" data-linha>
    <div class="row g-2">
      <div class="col-12 col-sm-4"><label class="form-label small mb-0 d-block">Parede<input class="form-control" name="parede_nome[]" maxlength="40" placeholder="Ex.: A, pia, janela" value="<?= h($p['nome'] ?? '') ?>"></label></div>
      <div class="col-6 col-sm-2"><label class="form-label small mb-0 d-block">Largura (cm)<input class="form-control" name="parede_largura[]" inputmode="decimal" maxlength="12" value="<?= h(str_replace('.', ',', (string) ($p['largura'] ?? ''))) ?>"></label></div>
      <div class="col-6 col-sm-2"><label class="form-label small mb-0 d-block">Altura (cm)<input class="form-control" name="parede_altura[]" inputmode="decimal" maxlength="12" value="<?= h(str_replace('.', ',', (string) ($p['altura'] ?? ''))) ?>"></label></div>
      <div class="col-10 col-sm-3"><label class="form-label small mb-0 d-block">Observação<input class="form-control" name="parede_obs[]" maxlength="200" value="<?= h($p['obs'] ?? '') ?>"></label></div>
      <div class="col-2 col-sm-1 d-flex align-items-end"><button class="btn btn-outline-danger link-alvo w-100" type="button" data-remover-linha aria-label="Remover parede" title="Remover"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
    </div>
  </div>
<?php };
$linhaPonto = static function (array $p = []): void { ?>
  <div class="border rounded p-2 mb-2" data-linha>
    <div class="row g-2">
      <div class="col-12 col-sm-3"><label class="form-label small mb-0 d-block">Tipo<select class="form-select" name="ponto_tipo[]"><?php foreach (Medicoes::TIPOS_PONTO as $k => $rot): ?><option value="<?= h($k) ?>"<?= ($p['tipo'] ?? '') === $k ? ' selected' : '' ?>><?= h($rot) ?></option><?php endforeach; ?></select></label></div>
      <div class="col-12 col-sm-3"><label class="form-label small mb-0 d-block">Posição<input class="form-control" name="ponto_posicao[]" maxlength="80" placeholder="Ex.: parede A, 120 cm da esquerda" value="<?= h($p['posicao'] ?? '') ?>"></label></div>
      <div class="col-5 col-sm-2"><label class="form-label small mb-0 d-block">Altura (cm)<input class="form-control" name="ponto_altura[]" inputmode="decimal" maxlength="12" value="<?= h(str_replace('.', ',', (string) ($p['altura'] ?? ''))) ?>"></label></div>
      <div class="col-5 col-sm-3"><label class="form-label small mb-0 d-block">Observação<input class="form-control" name="ponto_obs[]" maxlength="200" value="<?= h($p['obs'] ?? '') ?>"></label></div>
      <div class="col-2 col-sm-1 d-flex align-items-end"><button class="btn btn-outline-danger link-alvo w-100" type="button" data-remover-linha aria-label="Remover ponto" title="Remover"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
    </div>
  </div>
<?php };
$formAmbiente = static function (array $a, string $suf) use ($base, $ambientesVenda, $linhaParede, $linhaPonto): void { ?>
  <form method="post" action="<?= h($base . '/ambientes/salvar') ?>" class="mt-2">
    <?= Csrf::campo() ?>
    <?php if (!empty($a['id'])): ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><?php endif; ?>
    <div class="row g-2 mb-2">
      <div class="col-12 col-sm-6">
        <label class="form-label" for="aNome<?= $suf ?>">Ambiente</label>
        <input class="form-control" id="aNome<?= $suf ?>" name="nome" maxlength="80" required placeholder="Ex.: Cozinha" value="<?= h($a['nome'] ?? '') ?>">
      </div>
      <?php if ($ambientesVenda): ?>
      <div class="col-12 col-sm-6">
        <label class="form-label" for="aVenda<?= $suf ?>">Ambiente da proposta (opcional)</label>
        <select class="form-select" id="aVenda<?= $suf ?>" name="ambiente_id">
          <option value="">—</option>
          <?php foreach ($ambientesVenda as $av): ?><option value="<?= (int) $av['id'] ?>"<?= (int) ($a['ambiente_id'] ?? 0) === (int) $av['id'] ? ' selected' : '' ?>><?= h($av['descricao'] ?: ($av['linha'] ?: 'Ambiente #' . (int) $av['id'])) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
    </div>
    <fieldset class="mb-2">
      <legend class="fs-6 fw-semibold mb-1">Paredes</legend>
      <div id="paredes<?= $suf ?>">
        <?php foreach (($a['paredes'] ?? []) ?: [[]] as $p) { $linhaParede($p); } ?>
      </div>
      <template id="tplParede<?= $suf ?>"><?php $linhaParede(); ?></template>
      <button class="btn btn-outline-secondary link-alvo" type="button" data-add-linha="tplParede<?= $suf ?>" data-alvo="paredes<?= $suf ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Parede</button>
    </fieldset>
    <fieldset class="mb-2">
      <legend class="fs-6 fw-semibold mb-1">Pontos elétricos, de água e de gás</legend>
      <div id="pontos<?= $suf ?>">
        <?php foreach (($a['pontos'] ?? []) ?: [[]] as $p) { $linhaPonto($p); } ?>
      </div>
      <template id="tplPonto<?= $suf ?>"><?php $linhaPonto(); ?></template>
      <button class="btn btn-outline-secondary link-alvo" type="button" data-add-linha="tplPonto<?= $suf ?>" data-alvo="pontos<?= $suf ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Ponto</button>
    </fieldset>
    <label class="form-label" for="aObs<?= $suf ?>">Observações do ambiente</label>
    <textarea class="form-control mb-2" id="aObs<?= $suf ?>" name="observacao" rows="2" maxlength="2000"><?= h($a['observacao'] ?? '') ?></textarea>
    <button class="btn btn-primary link-alvo w-100" type="submit">Salvar ambiente</button>
  </form>
<?php };
?>
<section class="card mb-3" aria-labelledby="tMed">
  <div class="card-body">
    <h2 class="h5 mb-1" id="tMed"><?= h($contato['nome']) ?></h2>
    <div class="small text-body-secondary">
      <?= $compromisso ? 'Medição agendada para ' . h(data_br($compromisso['inicio'])) : 'Ficha aberta em ' . h(data_br($m['criado_em'])) ?>
      <?php if ($compromisso && $compromisso['endereco']): ?> · <i class="bi bi-geo-alt" aria-hidden="true"></i> <?= h($compromisso['endereco']) ?><?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-2">
      <a class="btn btn-outline-secondary link-alvo" href="<?= h(url('/oportunidades/' . (int) $op['id'])) ?>"><i class="bi bi-person" aria-hidden="true"></i> Ficha do cliente</a>
      <?php if ($m['pedido_id'] !== null): ?><a class="btn btn-outline-secondary link-alvo" href="<?= h(url('/pedidos/' . (int) $m['pedido_id'])) ?>"><i class="bi bi-box-seam" aria-hidden="true"></i> Pedido</a><?php endif; ?>
    </div>
  </div>
</section>

<?php foreach ($ambientes as $a): $aid = (int) $a['id']; ?>
<section class="card mb-3" id="amb<?= $aid ?>" aria-labelledby="tAmb<?= $aid ?>">
  <div class="card-body">
    <h2 class="h6" id="tAmb<?= $aid ?>"><i class="bi bi-house-door" aria-hidden="true"></i> <?= h($a['nome']) ?></h2>
    <?php if ($a['paredes']): ?>
    <div class="table-responsive"><table class="table table-sm mb-2">
      <caption class="visually-hidden">Paredes de <?= h($a['nome']) ?></caption>
      <thead><tr><th scope="col">Parede</th><th scope="col" class="text-end">Largura</th><th scope="col" class="text-end">Altura</th><th scope="col">Obs.</th></tr></thead>
      <tbody><?php foreach ($a['paredes'] as $p): ?><tr><td><?= h($p['nome'] ?: '—') ?></td><td class="text-end text-nowrap"><?= h($cm($p['largura'])) ?></td><td class="text-end text-nowrap"><?= h($cm($p['altura'])) ?></td><td><?= h($p['obs']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php else: ?><p class="small text-body-secondary mb-1">Sem paredes medidas.</p><?php endif; ?>
    <?php if ($a['pontos']): ?>
    <ul class="small mb-2">
      <?php foreach ($a['pontos'] as $p): ?><li><strong><?= h(Medicoes::TIPOS_PONTO[$p['tipo']] ?? $p['tipo']) ?></strong>: <?= h($p['posicao'] ?: '—') ?><?= $p['altura'] !== '' ? ' · altura ' . h($cm($p['altura'])) : '' ?><?= $p['obs'] !== '' ? ' · ' . h($p['obs']) : '' ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if ($a['observacao']): ?><p class="small texto-anotacao mb-2"><?= nl2br(h($a['observacao'])) ?></p><?php endif; ?>
    <?php if ($a['fotos']): ?>
    <ul class="list-unstyled d-flex flex-wrap gap-2 mb-2">
      <?php foreach ($a['fotos'] as $fid): ?>
      <li class="text-center">
        <a href="<?= h($base . '/fotos/' . $fid) ?>" target="_blank" rel="noopener"><img src="<?= h($base . '/fotos/' . $fid) ?>" alt="Foto de <?= h($a['nome']) ?>" width="96" height="96" class="rounded border object-fit-cover" loading="lazy"></a>
        <form method="post" action="<?= h($base . '/fotos/' . $fid . '/apagar') ?>"><?= Csrf::campo() ?><button class="btn btn-link btn-sm text-danger link-alvo" type="submit" data-confirmar="Apagar esta foto?">Apagar</button></form>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <form method="post" action="<?= h($base . '/ambientes/' . $aid . '/fotos') ?>" enctype="multipart/form-data" class="mb-2" data-fotos-reduzir>
      <?= Csrf::campo() ?>
      <label class="form-label" for="f<?= $aid ?>">Fotos do ambiente</label>
      <input class="form-control mb-2" type="file" id="f<?= $aid ?>" name="fotos[]" accept="image/*" capture="environment" multiple required>
      <button class="btn btn-outline-primary link-alvo" type="submit"><i class="bi bi-camera" aria-hidden="true"></i> Enviar fotos</button>
    </form>
    <details>
      <summary class="link-alvo">Editar medidas</summary>
      <?php $formAmbiente($a, (string) $aid); ?>
    </details>
    <form method="post" action="<?= h($base . '/ambientes/' . $aid . '/apagar') ?>" class="mt-2">
      <?= Csrf::campo() ?>
      <button class="btn btn-link text-danger link-alvo p-0" type="submit" data-confirmar="Apagar o ambiente <?= h($a['nome']) ?> com as medidas e fotos?">Apagar ambiente</button>
    </form>
  </div>
</section>
<?php endforeach; ?>

<section class="card mb-3" aria-labelledby="tNovoAmb">
  <div class="card-body">
    <h2 class="h6" id="tNovoAmb"><i class="bi bi-plus-circle" aria-hidden="true"></i> <?= $ambientes ? 'Outro ambiente' : 'Primeiro ambiente' ?></h2>
    <?php $formAmbiente([], 'Novo'); ?>
  </div>
</section>

<section class="card mb-3" aria-labelledby="tObsMed">
  <div class="card-body">
    <h2 class="h6" id="tObsMed">Observações gerais da medição</h2>
    <form method="post" action="<?= h($base . '/salvar') ?>">
      <?= Csrf::campo() ?>
      <label class="visually-hidden" for="mObsGeral">Observações gerais</label>
      <textarea class="form-control mb-2" id="mObsGeral" name="observacao" rows="3" maxlength="4000" placeholder="Acesso, prumo, piso, rodapé, janelas..."><?= h($m['observacao'] ?? '') ?></textarea>
      <button class="btn btn-primary link-alvo w-100" type="submit">Salvar observações</button>
    </form>
  </div>
</section>

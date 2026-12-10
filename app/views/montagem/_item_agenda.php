<?php
// Lote 4: ações extras do compromisso na agenda/ficha. Medição → ficha de medição; montagem → equipe e tela da montagem.
// Espera $c (linha de CompromissoRepository) e $voltar. Sem a migration 017 não mostra nada.
if (!EquipesMontagem::disponivel() || !in_array($c['tipo'], ['medicao', 'montagem'], true)) {
    return;
}
$cid = (int) $c['id'];
if ($c['tipo'] === 'medicao'):
    if ($c['oportunidade_id'] === null) {
        return;
    }
?>
<form method="post" action="<?= h(url('/medicoes/criar')) ?>">
  <?= Csrf::campo() ?><input type="hidden" name="compromisso_id" value="<?= $cid ?>">
  <button class="btn btn-outline-primary" type="submit" title="Ficha de medição"><i class="bi bi-rulers" aria-hidden="true"></i><span class="d-none d-sm-inline"> Ficha de medição</span><span class="visually-hidden d-sm-none">Ficha de medição</span></button>
</form>
<?php
    return;
endif;
$equipes = EquipesMontagem::nomes();
$atual = $c['equipe_id'] ?? null;
?>
<a class="btn btn-outline-primary" href="<?= h(url('/montagem/' . $cid)) ?>" title="Abrir a montagem"><i class="bi bi-tools" aria-hidden="true"></i><span class="d-none d-sm-inline"> Montagem</span><span class="visually-hidden d-sm-none">Abrir a montagem</span></a>
<?php if (Acesso::ehGestor()): ?>
<form method="post" action="<?= h(url('/agenda/' . $cid . '/equipe')) ?>" class="d-flex flex-wrap gap-1 w-100">
  <?= Csrf::campo() ?><input type="hidden" name="voltar" value="<?= h($voltar) ?>">
  <label class="visually-hidden" for="eq<?= $cid ?>">Equipe da montagem</label>
  <select class="form-select w-auto flex-grow-1" id="eq<?= $cid ?>" name="equipe_id">
    <option value="">Sem equipe</option>
    <?php foreach ($equipes as $eid => $e): if (!(int) $e['ativo'] && (int) $atual !== $eid) { continue; } ?>
    <option value="<?= $eid ?>"<?= (int) $atual === $eid ? ' selected' : '' ?>><?= h($e['nome']) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-outline-secondary" type="submit">Salvar</button>
</form>
<?php elseif ($atual !== null): ?>
<span class="badge text-bg-light border align-self-center"><i class="bi bi-people" aria-hidden="true"></i> <?= h($equipes[(int) $atual]['nome'] ?? 'Equipe') ?></span>
<?php endif; ?>

<?php
// Lote 4 (4.2): filtro da agenda por equipe de montagem (?equipe=ID). Sem a migration 017 ou sem equipes, não aparece.
$equipes = EquipesMontagem::nomes();
if (!$equipes) {
    return;
}
$sel = is_string($_GET['equipe'] ?? null) && ctype_digit($_GET['equipe']) ? (int) $_GET['equipe'] : 0;
?>
<div class="col-12 col-sm-6 col-lg-4">
  <label class="form-label" for="agEquipe">Equipe de montagem</label>
  <select class="form-select" id="agEquipe" name="equipe">
    <option value="">Todas</option>
    <?php foreach ($equipes as $id => $e): ?><option value="<?= (int) $id ?>"<?= $sel === (int) $id ? ' selected' : '' ?>><?= h($e['nome']) ?><?= (int) $e['ativo'] ? '' : ' (inativa)' ?></option><?php endforeach; ?>
  </select>
</div>

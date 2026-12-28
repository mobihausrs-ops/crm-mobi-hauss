<?php
// Barra de ferramentas dos relatórios (não sai na impressão): seletor de mês, Apresentar, tela cheia e Salvar PDF.
$base = $rota;
?>
<div class="rel-barra no-print d-flex flex-wrap align-items-end gap-2">
  <form method="get" action="<?= h(url($base)) ?>" class="d-flex flex-wrap align-items-end gap-2" data-rel-mes>
    <?php if ($apresentar): ?><input type="hidden" name="apresentar" value="1"><?php endif; ?>
    <div>
      <label class="form-label small mb-1" for="relMes">Mês</label>
      <select class="form-select" id="relMes" name="mes" data-rel-mes-select>
        <?php foreach ($meses as $m): ?>
        <option value="<?= h($m['valor']) ?>"<?= $m['valor'] === $f['mes'] ? ' selected' : '' ?>><?= h($m['rotulo']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn btn-outline-secondary" data-rel-mes-botao>Ver</button>
  </form>
  <div class="ms-auto d-flex flex-wrap gap-2">
    <?php if ($apresentar): ?>
    <a class="btn btn-outline-secondary" href="<?= h(url($base . '?mes=' . $f['mes'])) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar ao CRM</a>
    <button type="button" class="btn btn-outline-secondary" data-tela-cheia><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i> Tela cheia</button>
    <?php else: ?>
    <a class="btn btn-outline-secondary" href="<?= h(url($base . '?mes=' . $f['mes'] . '&apresentar=1')) ?>"><i class="bi bi-easel" aria-hidden="true"></i> Apresentar</a>
    <?php endif; ?>
    <button type="button" class="btn btn-primary" data-imprimir><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Salvar PDF</button>
  </div>
</div>

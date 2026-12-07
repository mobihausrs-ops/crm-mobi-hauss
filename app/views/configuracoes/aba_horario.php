<form method="post" action="<?= h(url('/configuracoes/horario/salvar')) ?>">
  <?= Csrf::campo() ?>
  <div class="card mb-3">
    <div class="card-body">
      <h2 class="h6">Horário comercial</h2>
      <p class="small text-body-secondary">Usado na Etapa 3: o alerta de lead sem atendimento só conta dentro deste horário.</p>
      <?php foreach (ConfiguracoesController::DIAS as $dia => $rotulo):
          $h = $horario[$dia] ?? null;
          $aberto = is_array($h);
      ?>
      <div class="row g-2 align-items-center mb-2 linha-dia">
        <div class="col-12 col-sm-3">
          <div class="form-check form-switch m-0">
            <input class="form-check-input" type="checkbox" role="switch" id="<?= $dia ?>_aberto" name="<?= $dia ?>_aberto" value="1"<?= $aberto ? ' checked' : '' ?> data-alterna-dia="<?= $dia ?>">
            <label class="form-check-label" for="<?= $dia ?>_aberto"><?= h($rotulo) ?></label>
          </div>
        </div>
        <div class="col-6 col-sm-3">
          <label class="visually-hidden" for="<?= $dia ?>_abre"><?= h($rotulo) ?>: abre às</label>
          <input type="time" class="form-control" id="<?= $dia ?>_abre" name="<?= $dia ?>_abre" value="<?= h($aberto ? $h[0] : '08:00') ?>" data-dia="<?= $dia ?>"<?= $aberto ? '' : ' disabled' ?>>
        </div>
        <div class="col-6 col-sm-3">
          <label class="visually-hidden" for="<?= $dia ?>_fecha"><?= h($rotulo) ?>: fecha às</label>
          <input type="time" class="form-control" id="<?= $dia ?>_fecha" name="<?= $dia ?>_fecha" value="<?= h($aberto ? $h[1] : '18:00') ?>" data-dia="<?= $dia ?>"<?= $aberto ? '' : ' disabled' ?>>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card mb-3">
    <div class="card-body row g-3">
      <div class="col-12 col-md-6">
        <label class="form-label" for="fuso_horario">Fuso horário</label>
        <select class="form-select" id="fuso_horario" name="fuso_horario">
          <?php foreach (ConfiguracoesController::FUSOS as $valor => $rotulo): ?>
          <option value="<?= h($valor) ?>"<?= $valor === $fuso ? ' selected' : '' ?>><?= h($rotulo) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label" for="alerta_sem_atendimento_min">Alerta de lead sem atendimento (minutos)</label>
        <input type="number" class="form-control" id="alerta_sem_atendimento_min" name="alerta_sem_atendimento_min" min="1" max="240" inputmode="numeric" value="<?= h($alertaMin) ?>" required>
      </div>
    </div>
  </div>
  <button class="btn btn-primary" type="submit">Salvar horário</button>
</form>

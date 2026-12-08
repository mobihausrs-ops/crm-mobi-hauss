<?php
// Filtros comuns dos painéis (GET). $acao = caminho do painel; $comCampanha = mostra o filtro de campanha.
$opcoes = static function (array $itens, ?string $sel, string $vazio, string $chaveId = 'id', string $chaveNome = 'nome'): string {
    $h = '<option value="">' . h($vazio) . '</option>';
    foreach ($itens as $i) {
        $id = (string) $i[$chaveId];
        $h .= '<option value="' . h($id) . '"' . ($sel !== null && $sel === $id ? ' selected' : '') . '>' . h($i[$chaveNome]) . '</option>';
    }
    return $h;
};
$s = static fn($v): ?string => $v === null ? null : (string) $v;
?>
<form method="get" action="<?= h(url($acao)) ?>" class="card card-body mb-3 filtros-painel" role="search" aria-label="Filtros do painel">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <label class="form-label" for="fPeriodo">Período</label>
      <select class="form-select" id="fPeriodo" name="periodo" data-periodo>
        <?php foreach (PainelFiltro::PERIODOS as $k => $rot): ?>
        <option value="<?= h($k) ?>"<?= $f['periodo'] === (string) $k ? ' selected' : '' ?>><?= h($rot) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-sm-3 col-lg-2" data-personalizado>
      <label class="form-label" for="fDe">De</label>
      <input type="date" class="form-control" id="fDe" name="de" value="<?= h($f['de']) ?>">
    </div>
    <div class="col-6 col-sm-3 col-lg-2" data-personalizado>
      <label class="form-label" for="fAte">Até</label>
      <input type="date" class="form-control" id="fAte" name="ate" value="<?= h($f['ate']) ?>">
    </div>
    <?php if (empty($semCoorte)): ?>
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <label class="form-label" for="fCoorte">Leitura das vendas</label>
      <select class="form-select" id="fCoorte" name="coorte" aria-describedby="fCoorteAjuda">
        <?php foreach (PainelFiltro::COORTES as $k => $rot): ?>
        <option value="<?= h($k) ?>"<?= $f['coorte'] === $k ? ' selected' : '' ?>><?= h($rot) ?><?= $k === 'lead' ? ' (padrão)' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <label class="form-label" for="fFunil">Funil</label>
      <select class="form-select" id="fFunil" name="funil"><?= $opcoes($funis, $s($f['funil']), 'Todos os funis') ?></select>
    </div>
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <label class="form-label" for="fLinha">Linha</label>
      <select class="form-select" id="fLinha" name="linha"><?= $opcoes($linhas, $s($f['linha']), 'Todas as linhas', 'id', 'valor') ?></select>
    </div>
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <label class="form-label" for="fOrigem">Origem</label>
      <select class="form-select" id="fOrigem" name="origem"><?= $opcoes($origens, $s($f['origem']), 'Todas as origens', 'id', 'valor') ?></select>
    </div>
    <?php if (!empty($comCampanha)): ?>
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <label class="form-label" for="fCampanha">Campanha</label>
      <select class="form-select" id="fCampanha" name="campanha"><?= $opcoes($campanhas, $s($f['campanha']), 'Todas as campanhas') ?></select>
    </div>
    <?php endif; ?>
    <div class="col-12 col-sm-6 col-lg-3 col-xxl-2">
      <button class="btn btn-primary w-100" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i>Aplicar filtros</button>
    </div>
  </div>
  <?php if (empty($semCoorte)): ?>
  <p class="small text-body-secondary mb-0 mt-2" id="fCoorteAjuda">
    <strong>Por data do lead</strong>: leads criados no período e as vendas que eles geraram, em qualquer data.
    <strong>Por data da venda</strong>: vendas fechadas no período (e orçamentos enviados no período), venham de leads de quando forem.
    Leads de teste e vendas canceladas ficam sempre fora.
  </p>
  <?php endif; ?>
</form>
<?php if (!empty($f['aviso'])): ?><div class="alert alert-warning"><?= h($f['aviso']) ?></div><?php endif; ?>
<p class="small text-body-secondary mb-3">
  Período: <strong><?= h(PainelFiltro::rotulo($f['de'], $f['ate'])) ?></strong>, comparado com <?= h(PainelFiltro::rotulo($f['ant_de'], $f['ant_ate'])) ?>.
  Números calculados às <?= h(data_br($geradoEm, 'H:i')) ?> (atualizam a cada 5 minutos). <?= h(ConfiguracoesController::rotuloFuso(fuso_exibicao()->getName())) ?>.
</p>

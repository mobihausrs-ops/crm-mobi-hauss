<?php
$nome = (string) (Auth::usuario()['nome'] ?? '');
$a = Alertas::resumo();
$cartoes = [
    ['Tarefas hoje', 'bi-calendar-check', '/tarefas?aba=hoje', $a['hoje'], false],
    ['Atrasadas', 'bi-alarm', '/tarefas?aba=atrasadas', $a['atrasadas'], $a['atrasadas'] > 0],
    ['Leads sem atendimento', 'bi-exclamation-circle', '/leads?alerta=sem_atendimento', $a['sem_atendimento'], $a['sem_atendimento'] > 0],
    ['Paradas há muito tempo', 'bi-hourglass-split', '/leads?alerta=parada', $a['paradas'], false],
];
?>
<p class="lead">Olá, <?= h(explode(' ', trim($nome))[0] ?? '') ?>.</p>
<div class="row g-3">
  <?php foreach ($cartoes as [$rotulo, $icone, $link, $n, $vermelho]): ?>
  <div class="col-12 col-sm-6 col-xl-3">
    <a class="card cartao-inicio h-100 text-decoration-none<?= $vermelho ? ' border-danger' : '' ?>" href="<?= h(url($link)) ?>">
      <div class="card-body d-flex align-items-center gap-3">
        <i class="bi <?= h($icone) ?> fs-2 <?= $vermelho ? 'text-danger' : 'text-primary' ?>" aria-hidden="true"></i>
        <div>
          <div class="fs-3 fw-semibold<?= $vermelho ? ' text-danger' : '' ?>"><?= (int) $n ?></div>
          <div class="text-body-secondary"><?= h($rotulo) ?></div>
        </div>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<?php
// Etapa 7: resultado do mês
$p = $painel;
$barra = static function (?float $pct, string $id, string $rotulo): string {
    if ($pct === null) {
        return '';
    }
    $larg = (int) round(max(0, min(100, $pct)));
    return '<div class="progress progresso-meta mt-2" role="progressbar" aria-labelledby="' . h($id) . '" aria-valuenow="' . $larg . '" aria-valuemin="0" aria-valuemax="100" aria-valuetext="' . h($rotulo) . '">'
        . '<div class="progress-bar" data-largura="' . $larg . '"></div></div>';
};
?>
<h2 class="h5 mt-4 mb-3">Resultado de <?= h(PaineisController::mesBr($p['mes'])) ?></h2>
<div class="row g-3 cartoes-inicio">
  <div class="col-12 col-md-6 col-xl-3">
    <div class="card h-100"><div class="card-body">
      <h3 class="cartao-rotulo" id="metaQtdRotulo">Vendas do mês<?= $p['meta_qtd'] !== null ? ' × meta' : '' ?></h3>
      <p class="cartao-valor mb-0"><?= (int) $p['vendas'] ?><?= $p['meta_qtd'] !== null ? ' <span class="fs-6 text-body-secondary fw-normal">de ' . (int) $p['meta_qtd'] . '</span>' : '' ?></p>
      <?= $barra($p['pct_qtd'], 'metaQtdRotulo', PainelFormato::num($p['pct_qtd'], 0) . '% da meta de quantidade') ?>
      <?php if ($p['pct_qtd'] !== null): ?><p class="cartao-nota mb-0 mt-1"><?= h(PainelFormato::num($p['pct_qtd'], 0)) ?>% da meta</p><?php endif; ?>
    </div></div>
  </div>
  <div class="col-12 col-md-6 col-xl-3">
    <div class="card h-100"><div class="card-body">
      <h3 class="cartao-rotulo" id="metaValorRotulo">Valor vendido<?= $p['meta_valor'] !== null ? ' × meta' : '' ?></h3>
      <?php $valorMes = PainelFormato::valor($p['valor'], 'moeda'); ?>
      <p class="cartao-valor<?= mb_strlen($valorMes) > 12 ? ' cartao-valor-longo' : '' ?> mb-0"><?= h($valorMes) ?></p>
      <?php if ($p['meta_valor'] !== null): ?><p class="cartao-nota mb-0">meta <?= h(moeda($p['meta_valor'])) ?></p><?php endif; ?>
      <?= $barra($p['pct_valor'], 'metaValorRotulo', PainelFormato::num($p['pct_valor'], 0) . '% da meta de valor') ?>
      <?php if ($p['pct_valor'] !== null): ?><p class="cartao-nota mb-0 mt-1"><?= h(PainelFormato::num($p['pct_valor'], 0)) ?>% da meta</p><?php endif; ?>
    </div></div>
  </div>
  <?php if (array_key_exists('roas', $p)): ?>
  <div class="col-12 col-md-6 col-xl-3">
    <a class="card h-100 cartao-inicio text-decoration-none" href="<?= h(url('/painel/trafego?periodo=mes&coorte=venda')) ?>"><div class="card-body">
      <h3 class="cartao-rotulo">ROAS do mês</h3>
      <p class="cartao-valor mb-0"><?= h(PainelFormato::valor($p['roas'], 'roas')) ?></p>
      <p class="cartao-nota mb-0">vendas de anúncio <?= h(moeda($p['valor_anuncio'])) ?> ÷ investimento <?= h(moeda($p['investimento'])) ?></p>
    </div></a>
  </div>
  <?php endif; ?>
  <div class="col-12 col-md-6 col-xl-3">
    <a class="card h-100 cartao-inicio text-decoration-none<?= $p['sem_resposta'] > 0 ? ' border-danger' : '' ?>" href="<?= h(url('/conversas')) ?>"><div class="card-body">
      <h3 class="cartao-rotulo">Conversas sem resposta</h3>
      <p class="cartao-valor mb-0<?= $p['sem_resposta'] > 0 ? ' text-danger' : '' ?>"><?= (int) $p['sem_resposta'] ?></p>
      <p class="cartao-nota mb-0">clientes esperando resposta agora</p>
    </div></a>
  </div>
</div>
<?php if ($p['meta_qtd'] === null && $p['meta_valor'] === null): ?>
<p class="small text-body-secondary mt-2 mb-0">Meta do mês não cadastrada<?= Acesso::ehGestor() ? ': cadastre em <a class="link-alvo" href="' . h(url('/configuracoes?aba=metas')) . '">Configurações &gt; Metas e painéis</a>' : '' ?>.</p>
<?php endif; ?>
<p class="small text-body-secondary mt-2">Vendas pela data da venda, sem leads de teste e sem canceladas. Atualizado às <?= h(data_br($geradoEm, 'H:i')) ?> (a cada 5 minutos).</p>

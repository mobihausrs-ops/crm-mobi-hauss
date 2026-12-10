<?php
// Lote 3 (3.5): painel financeiro. $ano, $anoAtual, $fin (gestor: investimento e custos), $d (meses, total)
$nomes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$graf = ['rotulos' => [], 'previsto' => [], 'recebido' => []];
foreach ($d['meses'] as $m => $x) {
    $graf['rotulos'][] = $nomes[(int) substr($m, 5, 2) - 1];
    $graf['previsto'][] = round($x['previsto'] / 100, 2);
    $graf['recebido'][] = round($x['recebido'] / 100, 2);
}
$br = static fn(?int $c): string => $c === null ? '—' : Dinheiro::br($c);
$t = $d['total'];
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <a class="btn btn-outline-secondary" href="<?= h(url('/painel/financeiro?ano=' . ($ano - 1))) ?>" aria-label="Ano anterior"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
  <div class="h5 mb-0"><?= (int) $ano ?></div>
  <?php if ($ano < $anoAtual + 5): ?><a class="btn btn-outline-secondary" href="<?= h(url('/painel/financeiro?ano=' . ($ano + 1))) ?>" aria-label="Próximo ano"><i class="bi bi-chevron-right" aria-hidden="true"></i></a><?php endif; ?>
  <a class="btn btn-outline-secondary ms-auto" href="<?= h(url('/financeiro')) ?>"><i class="bi bi-cash-coin" aria-hidden="true"></i> Financeiro</a>
</div>

<div class="row g-2 mb-3">
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Previsto no ano</div><div class="h5 mb-0"><?= h($br($t['previsto'])) ?></div></div></div></div>
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Recebido no ano</div><div class="h5 mb-0 text-success"><?= h($br($t['recebido'])) ?></div></div></div></div>
  <?php if ($fin): ?>
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Custo por venda recebida</div><div class="h5 mb-0"><?= h($br($t['custo_venda'])) ?></div><div class="small text-body-secondary">investimento ÷ <?= (int) $t['vendas_receb'] ?> venda(s) de anúncio</div></div></div></div>
  <div class="col-6 col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-body-secondary">Retorno sobre o recebido</div><div class="h5 mb-0"><?= $t['retorno'] === null ? '—' : h(number_format((float) $t['retorno'], 2, ',', '.')) . 'x' ?></div><div class="small text-body-secondary">recebido de anúncio ÷ investimento</div></div></div></div>
  <?php endif; ?>
</div>

<section class="card mb-3" aria-labelledby="tPrevRec">
  <div class="card-body">
    <h2 class="h5 mb-1" id="tPrevRec">Previsto × recebido por mês</h2>
    <p class="small text-body-secondary">Previsto = entrada e parcelas (não canceladas) que vencem no mês, pagas ou não. Recebido = recebimentos registrados com data no mês (sem os estornados).<?= Acesso::ehGestor() ? '' : ' Só os seus pedidos.' ?></p>
    <div class="grafico grafico-financeiro">
      <canvas id="graficoFinanceiro" role="img" aria-label="Gráfico de barras do previsto e do recebido por mês; os números estão na tabela abaixo."></canvas>
    </div>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Previsto e recebido por mês">
      <table class="table table-sm tabela-painel mb-0">
        <thead><tr>
          <th scope="col">Mês</th><th scope="col" class="text-end">Previsto</th><th scope="col" class="text-end">Recebido</th>
          <?php if ($fin): ?><th scope="col" class="text-end">Investimento</th><th scope="col" class="text-end">Vendas de anúncio c/ 1º recebimento</th><th scope="col" class="text-end">Custo por venda recebida</th><th scope="col" class="text-end">Recebido de anúncio</th><th scope="col" class="text-end">Retorno</th><?php endif; ?>
        </tr></thead>
        <tbody>
          <?php foreach ($d['meses'] as $m => $x): ?>
          <tr>
            <th scope="row"><?= h($nomes[(int) substr($m, 5, 2) - 1] . '/' . substr($m, 0, 4)) ?></th>
            <td class="text-end text-nowrap"><?= h($br($x['previsto'])) ?></td>
            <td class="text-end text-nowrap"><?= h($br($x['recebido'])) ?></td>
            <?php if ($fin): ?>
            <td class="text-end text-nowrap"><?= h($br($x['investimento'])) ?></td>
            <td class="text-end"><?= (int) $x['vendas_receb'] ?></td>
            <td class="text-end text-nowrap"><?= h($br($x['custo_venda'])) ?></td>
            <td class="text-end text-nowrap"><?= h($br($x['recebido_anuncio'])) ?></td>
            <td class="text-end"><?= $x['retorno'] === null ? '—' : h(number_format((float) $x['retorno'], 2, ',', '.')) . 'x' ?></td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php if ($fin): ?>
<p class="small text-body-secondary"><strong>Como ler os custos (só o gestor vê):</strong> investimento = Meta Ads no mês (mesma fonte do Painel de tráfego). Venda de anúncio com 1º recebimento = venda (não cancelada) de lead com campanha cujo primeiro pagamento registrado caiu no mês (cada venda conta uma vez). Custo por venda recebida = investimento do mês ÷ essas vendas. Retorno sobre o recebido = dinheiro que entrou de vendas de anúncio no mês ÷ investimento do mês. "—" = sem dado para calcular.</p>
<?php endif; ?>
<script type="application/json" id="dadosFinanceiro"><?= json_encode($graf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

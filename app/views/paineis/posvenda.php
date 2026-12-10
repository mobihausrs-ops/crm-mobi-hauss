<?php
// Etapa 9: painel de pós-venda. $d (cartoes, status, total_pedidos), $f e os dados comuns dos painéis.
$graficos = ['pedidos_status' => array_map(static fn($x) => ['rotulo' => $x['rotulo'], 'n' => $x['n']], $d['status'])];
?>
<?php View::partial('painel_filtros', get_defined_vars() + ['acao' => '/painel/posvenda', 'comCampanha' => false, 'semCoorte' => true]); ?>

<h2 class="h5 mb-2">Indicadores</h2>
<p class="small text-body-secondary">Os cartões marcados "situação atual" mostram como está agora; os outros contam o que foi registrado no período (entrega, resolução, nota NPS, avaliação pedida ou recebida). Pedidos cancelados com a venda e leads de teste ficam fora.</p>
<?php View::partial('painel_cartoes', ['cartoes' => $d['cartoes']]); ?>

<section class="card mb-4" aria-labelledby="tituloStatus">
  <div class="card-body">
    <h2 class="h5 mb-1" id="tituloStatus">Onde estão os pedidos agora?</h2>
    <p class="small text-body-secondary mb-2"><?= h(PainelFormato::plural((int) $d['total_pedidos'], 'pedido em andamento', 'pedidos em andamento')) ?> (situação atual, sem os cancelados).</p>
    <?php if ((int) $d['total_pedidos'] === 0): ?>
    <p class="text-body-secondary mb-0">Nenhum pedido ainda. O pedido nasce quando uma oportunidade vira venda fechada.</p>
    <?php else: ?>
    <div class="grafico grafico-motivos" data-altura="<?= count($d['status']) ?>">
      <canvas id="graficoPedidosStatus" role="img" aria-label="Gráfico de barras dos pedidos por status; os números estão na tabela abaixo."></canvas>
    </div>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Pedidos por status">
      <table class="table table-sm tabela-painel mb-0">
        <thead><tr><th scope="col">Status</th><th scope="col" class="text-end">Pedidos</th></tr></thead>
        <tbody>
          <?php foreach ($d['status'] as $x): ?>
          <tr>
            <th scope="row"><a href="<?= h(url('/pedidos')) ?>#colp<?= h($x['chave']) ?>"><?= h($x['rotulo']) ?></a></th>
            <td class="text-end"><?= (int) $x['n'] ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>

<?= Acesso::ehGestor() ? View::capturar('paineis/_custo_assistencia', ['f' => $f]) : '' /* Lote 4 (4.4): só gestor */ ?>
<p class="small text-body-secondary">Fonte: pedidos, assistências e compromissos do CRM. "—" = sem dado para calcular. Para ver um pedido, abra <a href="<?= h(url('/pedidos')) ?>">Pedidos</a>.</p>
<script type="application/json" id="dadosPainel"><?= json_encode($graficos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

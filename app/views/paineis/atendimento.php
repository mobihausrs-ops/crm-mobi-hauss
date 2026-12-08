<?php
$csv = static fn(string $t): string => url('/painel/atendimento/csv?' . $qs . '&tabela=' . $t);
$v = static fn($x, string $fmt): string => PainelFormato::valor($x, $fmt);
$graficos = [
    'faixas' => array_map(static fn($x) => ['rotulo' => $x['faixa'], 'taxa' => $x['taxa'], 'leads' => $x['leads']], $d['faixas']),
    'perda' => array_map(static fn($x) => ['rotulo' => $x['motivo'], 'n' => $x['n']], $d['motivos']['perda']),
    'nao_qualificado' => array_map(static fn($x) => ['rotulo' => $x['motivo'], 'n' => $x['n']], $d['motivos']['nao_qualificado']),
];
$calor = $d['calor'];
// Nível de cor da célula (0 = nenhuma, 1 a 6 = escala de um só tom); o número fica sempre escrito na célula
$nivel = static function (int $n) use ($calor): int {
    return $n <= 0 || $calor['max'] <= 0 ? 0 : max(1, (int) ceil(6 * $n / $calor['max']));
};
$cabecalho = static function (string $id, string $titulo, string $sub, string $tabela) use ($csv): string {
    return '<div class="d-flex flex-wrap align-items-start justify-content-between gap-2"><div>'
        . '<h2 class="h5 mb-1" id="' . h($id) . '">' . h($titulo) . '</h2>'
        . ($sub !== '' ? '<p class="small text-body-secondary mb-2">' . h($sub) . '</p>' : '')
        . '</div><a class="btn btn-outline-secondary btn-sm" href="' . h($csv($tabela)) . '"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a></div>';
};
$motivos = static function (string $id, array $lista, string $nome) use ($v): string {
    if (!$lista) {
        return '<p class="text-body-secondary mb-0">Nenhum lead nesta situação no período.</p>';
    }
    $h = '<div class="grafico grafico-motivos" data-altura="' . count($lista) . '"><canvas id="' . h($id) . '" role="img" aria-label="Gráfico de barras dos motivos; os números estão na tabela abaixo."></canvas></div>'
        . '<div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="' . h($nome) . '"><table class="table table-sm tabela-painel mb-0"><thead><tr>'
        . '<th scope="col">Motivo</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">% do total</th><th scope="col" class="text-end">Período anterior</th></tr></thead><tbody>';
    foreach ($lista as $x) {
        $h .= '<tr><th scope="row">' . h($x['motivo']) . '</th><td class="text-end">' . (int) $x['n'] . '</td><td class="text-end">' . h($v($x['pct'], 'pct')) . '</td><td class="text-end">' . (int) $x['anterior'] . '</td></tr>';
    }
    return $h . '</tbody></table></div>';
};
?>
<?php View::partial('painel_filtros', get_defined_vars() + ['acao' => '/painel/atendimento', 'comCampanha' => true]); ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
  <h2 class="h5 mb-0">Indicadores do período</h2>
  <a class="btn btn-outline-secondary btn-sm" href="<?= h($csv('indicadores')) ?>"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a>
</div>
<p class="small text-body-secondary">Tempo de resposta em minutos de horário comercial (Configurações &gt; Horário comercial): a noite, o fim de semana e o horário fechado não contam. Leads criados no período.<?= $f['coorte'] === 'venda' ? ' A conversão lead → venda é sempre pela data do lead (vendas dos leads criados no período).' : '' ?></p>
<?php View::partial('painel_cartoes', ['cartoes' => $d['cartoes']]); ?>

<section class="card mb-4" aria-labelledby="tituloFaixas">
  <div class="card-body">
    <?= $cabecalho('tituloFaixas', 'Quanto a demora na 1ª resposta custa em vendas?', 'Taxa de fechamento (vendas ÷ leads) dos leads do período, pela faixa de tempo da 1ª resposta.', 'faixas') ?>
    <div class="grafico grafico-faixas">
      <canvas id="graficoFaixas" role="img" aria-label="Gráfico de barras da taxa de fechamento por faixa de tempo da primeira resposta; os números estão na tabela abaixo."></canvas>
    </div>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Taxa de fechamento por faixa de tempo">
      <table class="table table-sm tabela-painel mb-0">
        <thead><tr><th scope="col">1ª resposta</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">Vendas</th><th scope="col" class="text-end">Taxa de fechamento</th><th scope="col" class="text-end">Período anterior</th></tr></thead>
        <tbody>
          <?php foreach ($d['faixas'] as $x): ?>
          <tr><th scope="row"><?= h($x['faixa']) ?></th><td class="text-end"><?= (int) $x['leads'] ?></td><td class="text-end"><?= (int) $x['vendas'] ?></td><td class="text-end"><?= h($v($x['taxa'], 'pct')) ?></td><td class="text-end"><?= h($v($x['taxa_anterior'], 'pct')) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<section class="card mb-4" aria-labelledby="tituloCalor">
  <div class="card-body">
    <?= $cabecalho('tituloCalor', 'Em que dias e horários os clientes mais escrevem?', 'Mensagens recebidas no WhatsApp no período (' . PainelFormato::num($calor['total']) . ' no total), por dia da semana e hora, no horário da loja. Quanto mais escura a célula, mais mensagens.', 'calor') ?>
    <?php if ($calor['total'] === 0): ?>
    <p class="text-body-secondary mb-0">Nenhuma mensagem recebida neste período.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Mapa de calor das mensagens recebidas (role para os lados)">
      <table class="table table-sm mapa-calor mb-0">
        <caption class="visually-hidden">Mensagens recebidas por dia da semana (linhas) e hora (colunas)</caption>
        <thead><tr><th scope="col">Dia</th><?php for ($hh = 0; $hh < 24; $hh++): ?><th scope="col" class="text-center"><?= sprintf('%02d', $hh) ?>h</th><?php endfor; ?><th scope="col" class="text-end">Total</th></tr></thead>
        <tbody>
          <?php foreach ($calor['linhas'] as $l): ?>
          <tr>
            <th scope="row"><?= h($l['dia']) ?></th>
            <?php foreach ($l['horas'] as $hh => $n): ?>
            <td class="calor-<?= $nivel((int) $n) ?>"><?= (int) $n ?: '<span class="visually-hidden">0</span>' ?></td>
            <?php endforeach; ?>
            <td class="text-end fw-semibold"><?= array_sum($l['horas']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="small text-body-secondary mt-2 mb-0 legenda-calor" aria-hidden="true">
      Menos <span class="calor-1"></span><span class="calor-2"></span><span class="calor-3"></span><span class="calor-4"></span><span class="calor-5"></span><span class="calor-6"></span> mais
    </p>
    <?php endif; ?>
  </div>
</section>

<div class="row g-3 mb-4">
  <section class="col-12 col-xl-6" aria-labelledby="tituloPerda">
    <div class="card h-100"><div class="card-body">
      <?= $cabecalho('tituloPerda', 'Por que perdemos vendas?', 'Leads do período que estão em etapa de perda, por motivo. Use os filtros de linha e campanha acima.', 'perda') ?>
      <?= $motivos('graficoPerda', $d['motivos']['perda'], 'Tabela dos motivos de perda') ?>
    </div></div>
  </section>
  <section class="col-12 col-xl-6" aria-labelledby="tituloNq">
    <div class="card h-100"><div class="card-body">
      <?= $cabecalho('tituloNq', 'Por que leads não se qualificam?', 'Leads do período em etapa de não qualificado, por motivo.', 'nao_qualificado') ?>
      <?= $motivos('graficoNq', $d['motivos']['nao_qualificado'], 'Tabela dos motivos de não qualificação') ?>
    </div></div>
  </section>
</div>

<section class="card mb-4" aria-labelledby="tituloEtapas">
  <div class="card-body">
    <?= $cabecalho('tituloEtapas', 'Onde os leads param e quanto tempo ficam em cada etapa?', 'Leads criados no período. "Chegaram" conta quem passou pela etapa ou por uma mais adiante; o tempo médio considera só as passagens já encerradas (histórico de etapas).', 'etapas') ?>
    <?php foreach ($d['etapas'] as $fu): ?>
    <h3 class="h6 mt-3"><?= h($fu['funil']) ?></h3>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Etapas do funil <?= h($fu['funil']) ?>">
      <table class="table table-sm tabela-painel mb-0">
        <thead><tr><th scope="col">Etapa</th><th scope="col" class="text-end">Chegaram</th><th scope="col" class="text-end">Conversão da etapa anterior</th><th scope="col" class="text-end">Tempo médio na etapa</th></tr></thead>
        <tbody>
          <?php foreach ($fu['etapas'] as $x): ?>
          <tr><th scope="row"><?= h($x['etapa']) ?></th><td class="text-end"><?= (int) $x['chegaram'] ?></td><td class="text-end"><?= h($v($x['taxa'], 'pct')) ?></td><td class="text-end"><?= $x['tipo'] === 'ganho' ? 'etapa final' : h($v($x['dias'], 'dias')) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($d['vendedores'] !== null): ?>
<section class="card mb-4" aria-labelledby="tituloVendedores">
  <div class="card-body">
    <?= $cabecalho('tituloVendedores', 'Como cada vendedor atende?', 'Leads criados no período, pelo vendedor da oportunidade.', 'vendedores') ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Por vendedor">
      <table class="table table-sm tabela-painel mb-0">
        <thead><tr><th scope="col">Vendedor</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">Tempo médio da 1ª resposta</th><th scope="col" class="text-end">% no prazo</th><th scope="col" class="text-end">Vendas</th><th scope="col" class="text-end">Faturamento</th><th scope="col" class="text-end">Conversão</th></tr></thead>
        <tbody>
          <?php foreach ($d['vendedores'] as $x): ?>
          <tr><th scope="row"><?= h($x['nome']) ?></th><td class="text-end"><?= (int) $x['leads'] ?></td><td class="text-end"><?= h($v($x['media'], 'min')) ?></td><td class="text-end"><?= h($v($x['no_prazo'], 'pct')) ?></td><td class="text-end"><?= (int) $x['vendas'] ?></td><td class="text-end"><?= h(moeda($x['faturamento'])) ?></td><td class="text-end"><?= h($v($x['conversao'], 'pct')) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php endif; ?>

<p class="small text-body-secondary">Fonte: oportunidades, conversas, mensagens, notificações, tarefas e histórico de etapas do CRM (sem leads de teste). "—" = sem dado para calcular.</p>
<script type="application/json" id="dadosPainel"><?= json_encode($graficos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

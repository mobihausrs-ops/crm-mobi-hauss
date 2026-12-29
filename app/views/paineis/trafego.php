<?php
$fin = (bool) $d['financeiro'];
$csv = static fn(string $t): string => url('/painel/trafego/csv?' . $qs . '&tabela=' . $t);
$v = static fn($x, string $fmt): string => PainelFormato::valor($x, $fmt);
$metaRoas = $d['meta_roas'];
$semCusto = !empty($d['sem_custo']);
$avisoSemCusto = 'Custos e ROAS em "—": o filtro de funil ou origem está ativo e o investimento não tem esse filtro (veja o aviso acima).';
$q = $d['qualidade'];
// Dados dos gráficos (só os números já permitidos ao perfil; o vendedor não recebe investimento)
$graficos = [
    'funil' => array_map(static fn($e) => ['rotulo' => $e['rotulo'], 'n' => $e['n']], $d['funil']),
    'diario' => $d['diario'],
    'financeiro' => $fin,
];
$celulaRoas = static function (array $x) use ($v): string {
    $txt = h($v($x['roas'], 'roas'));
    if (($x['roas_meta'] ?? null) === 'acima') {
        return '<span class="roas-acima"><i class="bi bi-arrow-up-circle-fill" aria-hidden="true"></i> ' . $txt . '<span class="visually-hidden"> (na meta ou acima)</span></span>';
    }
    if (($x['roas_meta'] ?? null) === 'abaixo') {
        return '<span class="roas-abaixo"><i class="bi bi-arrow-down-circle-fill" aria-hidden="true"></i> ' . $txt . '<span class="visually-hidden"> (abaixo da meta)</span></span>';
    }
    return $txt;
};
$colunas = [];
if ($fin) {
    $colunas += ['investimento' => ['Investimento', 'moeda'], 'conversas' => ['Conversas (Meta)', 'int']];
}
$colunas += ['leads' => ['Leads', 'int'], 'qualificados' => ['Qualificados', 'int'], 'orcamentos' => ['Orçamentos', 'int'], 'vendas' => ['Vendas', 'int'], 'faturamento' => ['Faturamento', 'moeda']];
if ($fin) {
    $colunas += ['custo_qualificado' => ['Custo por lead qualificado', 'moeda'], 'custo_venda' => ['Custo por venda', 'moeda'], 'roas' => ['ROAS', 'roas']];
}
$celulas = static function (array $x) use ($colunas, $v, $celulaRoas): string {
    $h = '';
    foreach ($colunas as $k => [, $fmt]) {
        $h .= '<td class="text-end">' . ($k === 'roas' ? $celulaRoas($x) : h($v($x[$k], $fmt))) . '</td>';
    }
    return $h;
};
$valoresOrdenacao = static function (array $x) use ($colunas): string {
    $o = ['nome' => mb_strtolower($x['nome'])];
    foreach (array_keys($colunas) as $k) {
        $o[$k] = $x[$k];
    }
    return json_encode($o, JSON_UNESCAPED_UNICODE);
};
?>
<?php View::partial('painel_filtros', get_defined_vars() + ['acao' => '/painel/trafego']); ?>

<?php if ($q['leads'] > 0): ?>
<div class="alert <?= ($q['pct'] ?? 0) >= 20 ? 'alert-warning' : 'alert-light border' ?> d-flex gap-2 align-items-start" role="status">
  <i class="bi bi-info-circle-fill mt-1" aria-hidden="true"></i>
  <div><strong>Qualidade da origem:</strong> <?= h(PainelFormato::num($q['pct'], 1)) ?>% dos leads do período
    (<?= h(PainelFormato::num($q['sem_origem'])) ?> de <?= h(PainelFormato::num($q['leads'])) ?>) estão sem origem de anúncio (sem campanha).
    <?php if (($q['pct'] ?? 0) >= 20 && Acesso::ehGestor()): ?>Confira em <a class="link-alvo" href="<?= h(url('/campanhas')) ?>">Campanhas &gt; Leads sem origem</a>.<?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
  <h2 class="h5 mb-0">Indicadores do período</h2>
  <a class="btn btn-outline-secondary btn-sm" href="<?= h($csv('indicadores')) ?>"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a>
</div>
<?php if ($semCusto): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start aviso-sem-custo" role="note">
  <i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i>
  <div><strong>Filtro de funil ou origem ativo:</strong> o investimento e as conversas vêm da Meta, que não conhece o funil nem a origem do CRM.
    Por isso custo por lead qualificado, custo por orçamento, custo por venda, ROAS e ROAS sobre margem aparecem como "—".
    O investimento mostrado é o total sem esse filtro (ele só acompanha o filtro de linha).</div>
</div>
<?php endif; ?>
<?php View::partial('painel_cartoes', ['cartoes' => $d['cartoes']]); ?>

<section class="card mb-4" aria-labelledby="tituloFunil">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
      <div>
        <h2 class="h5 mb-1" id="tituloFunil"><?= $fin ? 'Do anúncio à venda: quantos passam por cada etapa?' : 'Dos leads à venda: quantos passam por cada etapa?' ?></h2>
        <p class="small text-body-secondary mb-2"><?= $fin ? 'Só leads com origem de anúncio. Conversas = informadas pela Meta (outra fonte).' : 'Seus leads do período.' ?>
          <?= $f['coorte'] === 'venda' ? '<strong>Funil e taxas sempre pela data do lead</strong> (leads criados no período e até onde chegaram), também nesta leitura.' : '' ?></p>
      </div>
      <a class="btn btn-outline-secondary btn-sm" href="<?= h($csv('funil')) ?>"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a>
    </div>
    <ol class="funil-passos list-unstyled mb-3">
      <?php foreach ($d['funil'] as $i => $e): ?>
      <li>
        <span class="funil-rotulo"><?= h($e['rotulo']) ?></span>
        <span class="funil-n"><?= h(PainelFormato::num($e['n'])) ?></span>
        <?php if ($i > 0): ?><span class="funil-taxa"><i class="bi bi-arrow-return-right" aria-hidden="true"></i> <?= h($v($e['taxa'], 'pct')) ?> da etapa anterior<?= ($e['nota'] ?? '') !== '' ? ' (' . h($e['nota']) . ')' : '' ?></span><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ol>
    <div class="grafico grafico-funil">
      <canvas id="graficoFunil" role="img" aria-label="Gráfico de barras do funil; os números estão na lista acima."></canvas>
    </div>
  </div>
</section>

<section class="card mb-4" aria-labelledby="tituloCampanhas">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
      <div>
        <h2 class="h5 mb-1" id="tituloCampanhas">Quais campanhas trazem venda<?= $fin ? ' e a que custo' : '' ?>?</h2>
        <p class="small text-body-secondary mb-2">Venda conta para a campanha e o anúncio da oportunidade. Toque no nome para abrir conjuntos e anúncios; toque no título da coluna para ordenar.
          <?php if ($fin): ?>
            <?php if ($semCusto): ?><?= h($avisoSemCusto) ?>
            <?php elseif ($metaRoas !== null): ?>Meta de ROAS: <strong><?= h(PainelFormato::valor($metaRoas, 'roas')) ?></strong> (seta verde: na meta ou acima; seta vermelha: abaixo).
            <?php else: ?>Meta de ROAS não definida: defina em <a class="link-alvo" href="<?= h(url('/configuracoes?aba=metas')) ?>">Configurações &gt; Metas e painéis</a> para o destaque verde/vermelho.<?php endif; ?>
          <?php endif; ?>
        </p>
      </div>
      <a class="btn btn-outline-secondary btn-sm" href="<?= h($csv('campanhas')) ?>"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a>
    </div>
    <?php if (!$d['campanhas']['linhas']): ?>
    <p class="text-body-secondary mb-0"><?= $fin ? 'Nenhum lead nem investimento neste período.' : 'Nenhum lead neste período.' ?> Escolha outro período nos filtros.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Tabela por campanha (role para os lados)">
      <table class="table table-sm align-middle tabela-painel mb-0" data-ordenavel>
        <thead>
          <tr>
            <th scope="col" aria-sort="none"><button type="button" class="btn-ordenar" data-ordenar="nome">Campanha / conjunto / anúncio</button></th>
            <?php foreach ($colunas as $k => [$rot]): ?>
            <th scope="col" class="text-end" aria-sort="<?= ($fin ? 'investimento' : 'vendas') === $k ? 'descending' : 'none' ?>"><button type="button" class="btn-ordenar" data-ordenar="<?= h($k) ?>"><?= h($rot) ?></button></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <?php foreach ($d['campanhas']['linhas'] as $ci => $c): $idC = 'c' . $ci; ?>
        <tbody data-valores="<?= h($valoresOrdenacao($c)) ?>">
          <tr class="nivel-campanha">
            <th scope="row" class="nome-celula">
              <?php if ($c['filhos']): ?>
              <button type="button" class="btn-expandir" aria-expanded="false" data-expandir="<?= h($idC) ?>"><i class="bi bi-chevron-right" aria-hidden="true"></i><span><?= h($c['nome']) ?></span><span class="visually-hidden"> (mostrar conjuntos)</span></button>
              <?php else: ?><span class="nome-sem-botao"><?= h($c['nome']) ?></span><?php endif; ?>
            </th>
            <?= $celulas($c) ?>
          </tr>
          <?php foreach ($c['filhos'] as $ji => $j): $idJ = $idC . 'j' . $ji; ?>
          <tr class="nivel-conjunto d-none" data-pai="<?= h($idC) ?>">
            <th scope="row" class="nome-celula">
              <?php if ($j['filhos']): ?>
              <button type="button" class="btn-expandir" aria-expanded="false" data-expandir="<?= h($idJ) ?>"><i class="bi bi-chevron-right" aria-hidden="true"></i><span><?= h($j['nome']) ?></span><span class="visually-hidden"> (mostrar anúncios)</span></button>
              <?php else: ?><span class="nome-sem-botao"><?= h($j['nome']) ?></span><?php endif; ?>
            </th>
            <?= $celulas($j) ?>
          </tr>
          <?php foreach ($j['filhos'] as $a): ?>
          <tr class="nivel-anuncio d-none" data-pai="<?= h($idJ) ?>">
            <th scope="row" class="nome-celula"><span class="nome-sem-botao"><?= h($a['nome']) ?></span></th>
            <?= $celulas($a) ?>
          </tr>
          <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>
        <tfoot>
          <tr class="linha-total">
            <th scope="row">Total</th>
            <?= $celulas($d['campanhas']['total']) ?>
          </tr>
        </tfoot>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>

<section class="card mb-4" aria-labelledby="tituloDiario">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
      <div>
        <h2 class="h5 mb-1" id="tituloDiario"><?= $fin ? 'O investimento de cada dia virou leads qualificados e vendas?' : 'Quantos leads qualificados e vendas por dia?' ?></h2>
        <p class="small text-body-secondary mb-2"><?= $f['coorte'] === 'venda' ? 'Vendas pela data da venda; qualificados pelo dia de criação do lead.' : 'Qualificados e vendas pelo dia de criação do lead.' ?>
          <?= $fin ? 'Dois gráficos com o mesmo eixo de dias (valores em reais e quantidades não dividem o mesmo eixo).' : '' ?></p>
      </div>
      <a class="btn btn-outline-secondary btn-sm" href="<?= h($csv('diario')) ?>"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a>
    </div>
    <?php if ($fin): ?>
    <h3 class="h6 mt-2">Investimento por dia (R$)</h3>
    <div class="grafico grafico-diario">
      <canvas id="graficoInvestimento" role="img" aria-label="Gráfico de barras do investimento por dia; os valores estão na tabela abaixo do gráfico."></canvas>
    </div>
    <?php endif; ?>
    <h3 class="h6 mt-3">Leads qualificados e vendas por dia</h3>
    <div class="grafico grafico-diario">
      <canvas id="graficoDiario" role="img" aria-label="Gráfico de linhas de leads qualificados e vendas por dia; os valores estão na tabela abaixo do gráfico."></canvas>
    </div>
    <details class="mt-2">
      <summary class="link-alvo">Ver os números de cada dia em tabela</summary>
      <div class="table-responsive tabela-rolavel tabela-alta" tabindex="0" role="region" aria-label="Números por dia">
        <table class="table table-sm tabela-painel mb-0">
          <thead><tr><th scope="col">Dia</th><?php if ($fin): ?><th scope="col" class="text-end">Investimento</th><?php endif; ?><th scope="col" class="text-end">Leads qualificados</th><th scope="col" class="text-end">Vendas</th></tr></thead>
          <tbody>
            <?php foreach ($d['diario'] as $x): ?>
            <tr><th scope="row"><?= h(date('d/m/Y', strtotime($x['dia']))) ?></th><?php if ($fin): ?><td class="text-end"><?= h(moeda($x['investimento'])) ?></td><?php endif; ?><td class="text-end"><?= (int) $x['qualificados'] ?></td><td class="text-end"><?= (int) $x['vendas'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </details>
  </div>
</section>

<section class="card mb-4" aria-labelledby="tituloLinhas">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
      <div>
        <h2 class="h5 mb-1" id="tituloLinhas">Qual linha de produto <?= $fin ? 'dá mais retorno' : 'vende mais' ?>?</h2>
        <p class="small text-body-secondary mb-2">Venda com vários ambientes é repartida entre as linhas na proporção do valor de cada ambiente; sem ambientes, vai inteira para a linha principal.
          Uma venda com duas linhas conta nas duas em "Vendas".
          <?php if ($fin): ?>Investimento atribuído pela linha do anúncio (ou do conjunto, ou da campanha). ROAS sobre margem = ROAS × margem. A margem
          de cada venda é a do tipo de produto do lead (sem ela, a da linha), e a coluna mostra a média ponderada pelo faturamento de anúncio
          (<a class="link-alvo" href="<?= h(url('/configuracoes?aba=listas&tipo=tipo_produto')) ?>">margem em Configurações &gt; Listas</a>).<?php endif; ?>
          <?= $semCusto ? h($avisoSemCusto) : '' ?></p>
      </div>
      <a class="btn btn-outline-secondary btn-sm" href="<?= h($csv('linhas')) ?>"><i class="bi bi-download" aria-hidden="true"></i>Exportar CSV</a>
    </div>
    <?php if (!$d['linhas']): ?>
    <p class="text-body-secondary mb-0">Nenhuma venda nem investimento por linha neste período.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Tabela por linha de produto (role para os lados)">
      <table class="table table-sm align-middle tabela-painel mb-0">
        <thead>
          <tr>
            <th scope="col">Linha</th>
            <?php if ($fin): ?><th scope="col" class="text-end">Investimento atribuído</th><?php endif; ?>
            <th scope="col" class="text-end">Vendas</th>
            <th scope="col" class="text-end">Faturamento (rateado)</th>
            <th scope="col" class="text-end">Ticket médio</th>
            <?php if ($fin): ?>
            <th scope="col" class="text-end">Faturamento de anúncio</th>
            <th scope="col" class="text-end">ROAS</th>
            <th scope="col" class="text-end">Margem</th>
            <th scope="col" class="text-end">ROAS sobre margem</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($d['linhas'] as $x): ?>
          <tr>
            <th scope="row"><?= h($x['nome']) ?></th>
            <?php if ($fin): ?><td class="text-end"><?= h(moeda($x['investimento'])) ?></td><?php endif; ?>
            <td class="text-end"><?= (int) $x['vendas'] ?></td>
            <td class="text-end"><?= h(moeda($x['faturamento'])) ?></td>
            <td class="text-end"><?= h($v($x['ticket'], 'moeda')) ?></td>
            <?php if ($fin): ?>
            <td class="text-end"><?= h(moeda($x['faturamento_anuncio'])) ?></td>
            <td class="text-end"><?= h($v($x['roas'], 'roas')) ?></td>
            <td class="text-end"><?= $x['margem'] === null ? '<span title="Margem não informada em parte das vendas de anúncio (tipo de produto e linha)">—</span>' : h(PainelFormato::num($x['margem'], 1) . '%') ?></td>
            <td class="text-end"><?= h($v($x['roas_margem'], 'roas')) ?></td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>

<p class="small text-body-secondary">Fonte: oportunidades do CRM (sem leads de teste e sem vendas canceladas)<?= $fin ? ' e investimento/conversas da Meta Marketing API (Campanhas)' : '' ?>. "—" = sem dado para calcular (ex.: divisão por zero).</p>
<script type="application/json" id="dadosPainel"><?= json_encode($graficos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

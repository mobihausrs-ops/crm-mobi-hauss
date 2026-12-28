<?php
// Relatório de gestão (28/12/2026, só gestor). $f = RelatorioMes::filtro, $d = RelatorioGestao::dados.
// Gráficos desenhados pelo relatorios.js a partir do JSON #dadosRelatorio (sem script inline, por causa da CSP).
$c = $d['cartoes'];
$v = static fn(?array $x): string => $x ? PainelFormato::valor($x['valor'], $x['formato']) : '—';
$moeda = static fn(?float $x): string => PainelFormato::valor($x, 'moeda');
$pct = static fn(?float $x): string => PainelFormato::valor($x, 'pct');
$kpi = static function (string $rotulo, ?array $cartao, ?string $nota = null, ?string $texto = null, bool $destaque = false): string {
    return View::capturar('relatorios/_kpi', ['rotulo' => $rotulo, 'c' => $cartao, 'nota' => $nota, 'valorTexto' => $texto, 'destaque' => $destaque]);
};
$meta = $d['meta'];
$fat = (float) ($c['faturamento']['valor'] ?? 0);
$periodo = PainelFiltro::rotulo($f['de'], $f['ate']);
$periodoAnt = PainelFiltro::rotulo($f['ant_de'], $f['ant_ate']);
$graficos = [
    'ritmo' => $d['ritmo']['dias'],
    'linhas' => array_map(static fn(array $l): array => ['nome' => $l['nome'], 'faturamento' => (float) $l['faturamento']], $d['linhas']),
    'faixas' => array_map(static fn(array $x): array => ['faixa' => $x['faixa'], 'taxa' => $x['taxa'], 'leads' => $x['leads']], $d['faixas']),
    'rotulo_mes' => $f['rotulo'],
    'rotulo_anterior' => $f['rotulo_anterior'],
];
$semDados = $fat <= 0 && (int) ($c['leads']['valor'] ?? 0) === 0 && (float) ($c['investimento']['valor'] ?? 0) <= 0;
?>
<?= View::capturar('relatorios/_barra', ['rota' => $rota, 'apresentar' => $apresentar, 'meses' => $meses, 'f' => $f]) ?>

<article class="rel-doc" data-bs-theme="light" aria-labelledby="relTitulo">
  <header class="rel-capa">
    <img class="rel-capa-simbolo" src="<?= h(asset('img/marca/simbolo-mh.webp')) ?>" alt="Mobi Hauss" width="56" height="56">
    <div class="rel-capa-texto">
      <p class="rel-capa-sobre">Mobi Hauss · Móveis sob medida</p>
      <h2 class="rel-capa-titulo" id="relTitulo">Relatório de gestão comercial</h2>
      <p class="rel-capa-mes"><?= h($f['rotulo']) ?><?= $f['em_andamento'] ? ' <span class="rel-selo">mês em andamento</span>' : '' ?></p>
    </div>
    <dl class="rel-capa-info">
      <div><dt>Período</dt><dd><?= h($periodo) ?></dd></div>
      <div><dt>Comparado com</dt><dd><?= h($periodoAnt) ?></dd></div>
      <div><dt>Atualizado em</dt><dd><?= h(data_br($geradoEm)) ?></dd></div>
    </dl>
  </header>

  <?php if ($semDados): ?>
  <section class="rel-secao">
    <div class="rel-vazio">
      <i class="bi bi-inbox" aria-hidden="true"></i>
      <p class="mb-1 fw-semibold">Ainda não há vendas, leads nem investimento em <?= h($f['rotulo']) ?>.</p>
      <p class="mb-0">O relatório se monta sozinho conforme a equipe registra leads e vendas no CRM e a Meta informa o investimento.</p>
    </div>
  </section>
  <?php endif; ?>

  <!-- 1. Resumo -->
  <section class="rel-secao" aria-labelledby="relResumo">
    <h3 class="rel-h" id="relResumo"><span class="rel-num">01</span> Resumo do mês</h3>
    <div class="rel-hero">
      <div class="rel-hero-meta">
        <p class="rel-kpi-rotulo">Faturamento do mês</p>
        <p class="rel-hero-valor"><?= h($moeda($fat)) ?></p>
        <?php $dl = $fat > 0 || (float) $c['faturamento']['anterior'] > 0 ? PainelFormato::delta($c['faturamento']) : null; if ($dl): ?>
        <p class="rel-kpi-delta <?= h($dl['classe']) ?>"><i class="bi <?= h($dl['icone']) ?>" aria-hidden="true"></i><span class="visually-hidden"><?= h($dl['leitura']) ?>.</span> <?= h($dl['texto']) ?> <span class="rel-kpi-ant">· <?= h($f['rotulo_anterior']) ?> no mesmo período: <?= h($v(['valor' => $c['faturamento']['anterior'], 'formato' => 'moeda'])) ?></span></p>
        <?php endif; ?>
        <?php if ($meta['valor'] !== null): ?>
        <div class="rel-progresso" role="img" aria-label="<?= h(PainelFormato::num($meta['pct_valor'], 0)) ?>% da meta de <?= h($moeda($meta['valor'])) ?>">
          <div class="rel-progresso-barra" data-largura="<?= (int) round(min(100, (float) $meta['pct_valor'])) ?>"></div>
          <?php if ($meta['projecao'] !== null && $meta['valor'] > 0): ?><div class="rel-progresso-projecao" data-esquerda="<?= (int) round(min(100, $meta['projecao'] / $meta['valor'] * 100)) ?>" title="Projeção para o fim do mês"></div><?php endif; ?>
        </div>
        <p class="rel-hero-legenda">
          <strong><?= h(PainelFormato::num($meta['pct_valor'], 0)) ?>% da meta</strong> de <?= h($moeda($meta['valor'])) ?>
          <?php if ($meta['falta'] > 0): ?>· faltam <?= h($moeda($meta['falta'])) ?><?php else: ?>· <span class="rel-ok">meta atingida</span><?php endif; ?>
          <?php if ($meta['projecao'] !== null): ?><br>No ritmo atual, o mês fecha em <strong><?= h($moeda($meta['projecao'])) ?></strong> (<?= h(PainelFormato::num($meta['valor'] > 0 ? $meta['projecao'] / $meta['valor'] * 100 : null, 0)) ?>% da meta).<?php endif; ?>
        </p>
        <?php else: ?>
        <p class="rel-hero-legenda">Meta do mês não cadastrada (Configurações &gt; Metas e painéis).</p>
        <?php endif; ?>
      </div>
      <div class="rel-grade rel-grade-3">
        <?= $kpi('Vendas', $c['vendas'] ?? null, $meta['qtd'] !== null ? 'meta: ' . PainelFormato::plural($meta['qtd'], 'venda', 'vendas') : null) ?>
        <?= $kpi('Ticket médio', $c['ticket'] ?? null) ?>
        <?= $kpi('Leads no CRM', $c['leads'] ?? null) ?>
        <?= $kpi('Investimento em anúncios', $c['investimento'] ?? null) ?>
        <?= $kpi('ROAS', $c['roas'] ?? null, 'faturamento de anúncio ÷ investimento') ?>
        <?= $kpi('Custo por venda', $c['custo_venda'] ?? null, 'investimento ÷ vendas de anúncio') ?>
      </div>
    </div>
  </section>

  <!-- 2. Vendas -->
  <section class="rel-secao" aria-labelledby="relVendas">
    <h3 class="rel-h" id="relVendas"><span class="rel-num">02</span> Vendas</h3>
    <figure class="rel-fig">
      <figcaption class="rel-fig-titulo">O faturamento está no ritmo da meta?</figcaption>
      <p class="rel-fig-sub">Faturamento acumulado dia a dia em <?= h($f['rotulo']) ?>, comparado com a meta distribuída pelos dias e com <?= h($f['rotulo_anterior']) ?>.</p>
      <div class="rel-grafico rel-grafico-alto"><canvas id="gRitmo" role="img" aria-label="Faturamento acumulado por dia, meta e mês anterior"></canvas></div>
    </figure>
    <div class="rel-colunas">
      <figure class="rel-fig">
        <figcaption class="rel-fig-titulo">Quais linhas mais venderam?</figcaption>
        <p class="rel-fig-sub">Faturamento por linha de produto (vendas com vários ambientes divididas entre as linhas).</p>
        <?php if ($d['linhas']): ?>
        <div class="rel-grafico" data-altura-itens="<?= count($d['linhas']) ?>"><canvas id="gLinhas" role="img" aria-label="Faturamento por linha de produto"></canvas></div>
        <?php else: ?><p class="rel-vazio-mini">Nenhuma venda no mês.</p><?php endif; ?>
      </figure>
      <figure class="rel-fig">
        <figcaption class="rel-fig-titulo">Como a equipe está vendendo?</figcaption>
        <p class="rel-fig-sub">Vendas pela data da venda; leads e tempo de resposta pelos leads que chegaram no mês.</p>
        <?php if ($d['vendedores']): ?>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Desempenho da equipe no mês (role para o lado para ver todas as colunas)">
          <table class="table rel-tabela">
            <thead><tr><th scope="col">Vendedor</th><th scope="col" class="text-end">Vendas</th><th scope="col" class="text-end">Faturamento</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">1ª resposta</th></tr></thead>
            <tbody>
            <?php foreach ($d['vendedores'] as $vd): ?>
              <tr><th scope="row"><?= h($vd['nome']) ?></th><td class="text-end"><?= h(PainelFormato::num($vd['vendas'])) ?></td><td class="text-end"><?= h($moeda($vd['faturamento'])) ?></td><td class="text-end"><?= h(PainelFormato::num($vd['leads'])) ?></td><td class="text-end"><?= h(PainelFormato::valor($vd['media'], 'min')) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php else: ?><p class="rel-vazio-mini">Nenhum vendedor com movimento no mês.</p><?php endif; ?>
      </figure>
    </div>
  </section>

  <!-- 3. Marketing -->
  <section class="rel-secao" aria-labelledby="relMarketing">
    <h3 class="rel-h" id="relMarketing"><span class="rel-num">03</span> Marketing e anúncios</h3>
    <div class="rel-grade rel-grade-6">
      <?= $kpi('Investimento', $c['investimento'] ?? null, 'Meta Ads') ?>
      <?= $kpi('Conversas iniciadas', $c['conversas'] ?? null, 'informadas pela Meta') ?>
      <?= $kpi('Custo por lead qualificado', $c['custo_qualificado'] ?? null) ?>
      <?= $kpi('Custo por orçamento', $c['custo_orcamento'] ?? null) ?>
      <?= $kpi('ROAS', $c['roas'] ?? null) ?>
      <?= $kpi('ROAS sobre margem', null, $d['margem']['margem'] !== null ? 'margem média de ' . PainelFormato::num($d['margem']['margem'], 1) . '%' : ($d['margem']['sem_margem'] ? 'há venda sem margem cadastrada' : null), PainelFormato::valor($d['margem']['roas_margem'], 'roas')) ?>
    </div>
    <figure class="rel-fig">
      <figcaption class="rel-fig-titulo">Quais campanhas trouxeram retorno?</figcaption>
      <p class="rel-fig-sub">Campanhas com investimento ou venda no mês, da que mais faturou para a que menos faturou.</p>
      <?php if ($d['campanhas']): ?>
      <div class="table-responsive" tabindex="0" role="region" aria-label="Campanhas do mês (role para o lado para ver todas as colunas)">
        <table class="table rel-tabela">
          <thead><tr><th scope="col">Campanha</th><th scope="col" class="text-end">Investimento</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">Qualificados</th><th scope="col" class="text-end">Vendas</th><th scope="col" class="text-end">Faturamento</th><th scope="col" class="text-end">Custo por venda</th><th scope="col" class="text-end">ROAS</th></tr></thead>
          <tbody>
          <?php foreach ($d['campanhas'] as $cp): ?>
            <tr><th scope="row"><?= h($cp['nome']) ?></th><td class="text-end"><?= h($moeda($cp['investimento'])) ?></td><td class="text-end"><?= h(PainelFormato::num($cp['leads'])) ?></td><td class="text-end"><?= h(PainelFormato::num($cp['qualificados'])) ?></td><td class="text-end"><?= h(PainelFormato::num($cp['vendas'])) ?></td><td class="text-end"><?= h($moeda($cp['faturamento'])) ?></td><td class="text-end"><?= h(PainelFormato::valor($cp['custo_venda'], 'moeda')) ?></td><td class="text-end fw-semibold"><?= h(PainelFormato::valor($cp['roas'], 'roas')) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?><p class="rel-vazio-mini">Nenhuma campanha com investimento ou venda no mês.</p><?php endif; ?>
      <?php if ($d['qualidade']['sem_origem'] > 0): ?>
      <p class="rel-nota"><?= h(PainelFormato::plural($d['qualidade']['sem_origem'], 'lead do mês está', 'leads do mês estão')) ?> sem campanha (orgânico, indicação ou origem não identificada) e não entram nesta tabela.</p>
      <?php endif; ?>
    </figure>
  </section>

  <!-- 4. Funil -->
  <section class="rel-secao" aria-labelledby="relFunil">
    <h3 class="rel-h" id="relFunil"><span class="rel-num">04</span> Funil comercial</h3>
    <p class="rel-fig-titulo">Do anúncio à venda: quantos passam por cada etapa?</p>
    <p class="rel-fig-sub">Leads de anúncio que chegaram no mês e até onde foram. Conversas são o número informado pela Meta.</p>
    <?php $topo = max(1, (int) ($d['funil'][0]['n'] ?? 1)); ?>
    <ol class="rel-funil">
      <?php foreach ($d['funil'] as $i => $et): ?>
      <li class="rel-funil-etapa">
        <span class="rel-funil-nome"><?= h($et['rotulo']) ?></span>
        <span class="rel-funil-trilho"><span class="rel-funil-barra" data-largura="<?= (int) max(3, round($et['n'] / $topo * 100)) ?>"></span></span>
        <span class="rel-funil-n"><?= h(PainelFormato::num($et['n'])) ?></span>
        <span class="rel-funil-taxa"><?= $i > 0 ? h(PainelFormato::valor($et['taxa'], 'pct')) . ' <small>da etapa anterior</small>' : '' ?></span>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <!-- 5. Atendimento -->
  <section class="rel-secao" aria-labelledby="relAtendimento">
    <h3 class="rel-h" id="relAtendimento"><span class="rel-num">05</span> Atendimento</h3>
    <div class="rel-grade rel-grade-4">
      <?= $kpi('Tempo médio da 1ª resposta', $c['at_resp_media'] ?? null, 'em horário comercial') ?>
      <?= $kpi('Respondidos em até ' . (int) $d['prazo'] . ' min', $c['at_no_prazo'] ?? null) ?>
      <?= $kpi('Conversão de lead em venda', $c['at_conversao'] ?? null) ?>
      <?= $kpi('Follow-ups atrasados', $c['at_followups'] ?? null) ?>
    </div>
    <div class="rel-colunas">
      <figure class="rel-fig">
        <figcaption class="rel-fig-titulo">Responder rápido vende mais?</figcaption>
        <p class="rel-fig-sub">Percentual dos leads que viraram venda, pelo tempo até a 1ª resposta.</p>
        <div class="rel-grafico"><canvas id="gFaixas" role="img" aria-label="Conversão em venda por tempo de primeira resposta"></canvas></div>
      </figure>
      <figure class="rel-fig">
        <figcaption class="rel-fig-titulo">Por que perdemos vendas?</figcaption>
        <p class="rel-fig-sub">Principais motivos de perda registrados no mês.</p>
        <?php if ($d['motivos']): $maxM = max(1, max(array_column($d['motivos'], 'n'))); ?>
        <ul class="rel-ranking">
          <?php foreach ($d['motivos'] as $mo): ?>
          <li><span class="rel-ranking-nome"><?= h($mo['motivo']) ?></span><span class="rel-ranking-trilho"><span class="rel-ranking-barra" data-largura="<?= (int) round($mo['n'] / $maxM * 100) ?>"></span></span><span class="rel-ranking-n"><?= h(PainelFormato::num($mo['n'])) ?> <small>(<?= h(PainelFormato::valor($mo['pct'], 'pct')) ?>)</small></span></li>
          <?php endforeach; ?>
        </ul>
        <?php else: ?><p class="rel-vazio-mini">Nenhuma perda registrada no mês.</p><?php endif; ?>
      </figure>
    </div>
  </section>

  <!-- 6. Financeiro -->
  <section class="rel-secao" aria-labelledby="relFinanceiro">
    <h3 class="rel-h" id="relFinanceiro"><span class="rel-num">06</span> Recebimentos</h3>
    <div class="rel-grade rel-grade-3">
      <?= $kpi('Recebido no mês', ['valor' => $d['financeiro']['recebido'], 'anterior' => $d['financeiro']['recebido_anterior'], 'formato' => 'moeda', 'sobe_bom' => true]) ?>
      <?= $kpi('Previsto para o mês', null, 'entradas e parcelas com vencimento no mês', $moeda($d['financeiro']['previsto'])) ?>
      <?= $kpi('Recebido do previsto', null, null, $pct($d['financeiro']['pct'])) ?>
    </div>
  </section>

  <footer class="rel-rodape">
    <p><strong>Como ler:</strong> vendas e faturamento pela data da venda, sem vendas canceladas e sem leads de teste. Investimento, conversas e campanhas vêm da Meta (Gerenciador de Anúncios). ROAS = faturamento das vendas de anúncio ÷ investimento; ROAS sobre margem usa a margem do tipo de produto (Configurações &gt; Listas). "—" = sem dado para calcular. Setas comparam com <?= h($periodoAnt) ?>.</p>
    <p class="mb-0">CRM Mobi Hauss · gerado em <?= h(data_br($geradoEm)) ?> (horário de Brasília)</p>
  </footer>
</article>
<script type="application/json" id="dadosRelatorio"><?= json_encode($graficos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

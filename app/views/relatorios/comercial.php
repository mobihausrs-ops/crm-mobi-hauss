<?php
// Painel comercial (28/12/2026). $f = RelatorioMes::filtro, $d = RelatorioComercial::dados (no escopo do perfil).
// O gestor vê a loja e a equipe; vendedor e comercial veem só os próprios números e a própria meta.
$c = $d['cartoes'];
$moeda = static fn(?float $x): string => PainelFormato::valor($x, 'moeda');
$kpi = static function (string $rotulo, ?array $cartao, ?string $nota = null, ?string $texto = null, bool $destaque = false): string {
    return View::capturar('relatorios/_kpi', ['rotulo' => $rotulo, 'c' => $cartao, 'nota' => $nota, 'valorTexto' => $texto, 'destaque' => $destaque]);
};
$meta = $d['meta'];
$ag = $d['agora'];
$fat = (float) ($c['faturamento']['valor'] ?? 0);
$vendas = (int) ($c['vendas']['valor'] ?? 0);
$gestor = $d['gestor'];
$funis = [];
foreach ($d['funil_aberto'] as $l) {
    $funis[$l['funil']][] = $l;
}
$graficos = [
    'faixas' => array_map(static fn(array $x): array => ['faixa' => $x['faixa'], 'taxa' => $x['taxa'], 'leads' => $x['leads']], $d['faixas']),
];
$alerta = static fn(int $n): string => $n > 0 ? ' rel-alerta' : ' rel-alerta-ok';
?>
<?= View::capturar('relatorios/_barra', ['rota' => $rota, 'apresentar' => $apresentar, 'meses' => $meses, 'f' => $f]) ?>

<article class="rel-doc" data-bs-theme="light" aria-labelledby="relTitulo">
  <header class="rel-capa">
    <img class="rel-capa-simbolo" src="<?= h(asset('img/marca/simbolo-mh.webp')) ?>" alt="Mobi Hauss" width="56" height="56">
    <div class="rel-capa-texto">
      <p class="rel-capa-sobre"><?= $gestor ? 'Equipe comercial' : 'Seus números' ?></p>
      <h2 class="rel-capa-titulo" id="relTitulo">Painel comercial</h2>
      <p class="rel-capa-mes"><?= h($f['rotulo']) ?><?= $f['em_andamento'] ? ' <span class="rel-selo">mês em andamento</span>' : '' ?></p>
    </div>
    <dl class="rel-capa-info">
      <div><dt>Período</dt><dd><?= h(PainelFiltro::rotulo($f['de'], $f['ate'])) ?></dd></div>
      <div><dt>Atualizado em</dt><dd><?= h(data_br($geradoEm)) ?></dd></div>
      <?php if ($apresentar): ?><div><dt>Atualiza sozinho</dt><dd>a cada 5 minutos</dd></div><?php endif; ?>
    </dl>
  </header>

  <!-- Meta -->
  <section class="rel-secao" aria-labelledby="relMeta">
    <h3 class="rel-h" id="relMeta"><span class="rel-num">01</span> <?= $meta['loja'] ? 'Meta da loja' : 'Sua meta' ?></h3>
    <div class="rel-hero">
      <div class="rel-hero-meta">
        <p class="rel-kpi-rotulo">Vendido no mês</p>
        <p class="rel-hero-valor"><?= h($moeda($fat)) ?></p>
        <p class="rel-hero-legenda mt-0"><?= h(PainelFormato::plural($vendas, 'venda', 'vendas')) ?><?= $meta['qtd'] !== null ? ' de ' . h(PainelFormato::plural($meta['qtd'], 'venda', 'vendas')) . ' da meta' : '' ?></p>
        <?php if ($meta['valor'] !== null): ?>
        <div class="rel-progresso" role="img" aria-label="<?= h(PainelFormato::num($meta['pct_valor'], 0)) ?>% da meta de <?= h($moeda($meta['valor'])) ?>">
          <div class="rel-progresso-barra" data-largura="<?= (int) round(min(100, (float) $meta['pct_valor'])) ?>"></div>
        </div>
        <p class="rel-hero-legenda">
          <strong><?= h(PainelFormato::num($meta['pct_valor'], 0)) ?>% da meta</strong> de <?= h($moeda($meta['valor'])) ?>
          <?php if ($meta['falta_valor'] > 0): ?>
          · faltam <strong><?= h($moeda($meta['falta_valor'])) ?></strong><?= $meta['dias_restantes'] > 0 ? ' em ' . h(PainelFormato::plural($meta['dias_restantes'], 'dia', 'dias')) : '' ?>
          <?php else: ?>· <span class="rel-ok">meta atingida</span><?php endif; ?>
        </p>
        <?php else: ?>
        <p class="rel-hero-legenda"><?= $meta['loja'] ? 'Meta do mês não cadastrada (Configurações &gt; Metas e painéis).' : 'Sem meta individual cadastrada para você neste mês.' ?></p>
        <?php endif; ?>
      </div>
      <div class="rel-grade rel-grade-3">
        <?= $kpi('Leads no mês', $c['leads'] ?? null) ?>
        <?= $kpi('Leads qualificados', $c['pct_qualificados'] ?? null) ?>
        <?= $kpi('Orçamentos enviados', $c['orcamentos'] ?? null) ?>
        <?= $kpi('Vendas', $c['vendas'] ?? null) ?>
        <?= $kpi('Ticket médio', $c['ticket'] ?? null) ?>
        <?= $kpi('Conversão em venda', $c['at_conversao'] ?? null) ?>
      </div>
    </div>
  </section>

  <!-- Agora -->
  <section class="rel-secao" aria-labelledby="relAgora">
    <h3 class="rel-h" id="relAgora"><span class="rel-num">02</span> O que precisa de atenção agora</h3>
    <div class="rel-grade rel-grade-5">
      <a class="rel-kpi rel-kpi-link<?= $alerta($ag['sem_atendimento']) ?>" href="<?= h(url('/leads?alerta=sem_atendimento')) ?>">
        <span class="rel-kpi-rotulo">Leads sem atendimento</span><span class="rel-kpi-valor"><?= h(PainelFormato::num($ag['sem_atendimento'])) ?></span><span class="rel-kpi-nota">há mais de <?= (int) Automacoes::minutosAlerta() ?> min</span>
      </a>
      <a class="rel-kpi rel-kpi-link<?= $alerta($ag['atrasadas']) ?>" href="<?= h(url('/tarefas?aba=atrasadas')) ?>">
        <span class="rel-kpi-rotulo">Tarefas atrasadas</span><span class="rel-kpi-valor"><?= h(PainelFormato::num($ag['atrasadas'])) ?></span><span class="rel-kpi-nota">follow-ups e retornos vencidos</span>
      </a>
      <a class="rel-kpi rel-kpi-link" href="<?= h(url('/tarefas?aba=hoje')) ?>">
        <span class="rel-kpi-rotulo">Tarefas para hoje</span><span class="rel-kpi-valor"><?= h(PainelFormato::num($ag['hoje'])) ?></span><span class="rel-kpi-nota">ainda por fazer</span>
      </a>
      <a class="rel-kpi rel-kpi-link<?= $ag['paradas'] > 0 ? ' rel-atencao' : '' ?>" href="<?= h(url('/kanban')) ?>">
        <span class="rel-kpi-rotulo">Oportunidades paradas</span><span class="rel-kpi-valor"><?= h(PainelFormato::num($ag['paradas'])) ?></span><span class="rel-kpi-nota">tempo demais na mesma etapa</span>
      </a>
      <div class="rel-kpi rel-kpi-destaque">
        <span class="rel-kpi-rotulo">Em negociação</span><span class="rel-kpi-valor"><?= h($moeda($ag['em_negociacao'])) ?></span><span class="rel-kpi-nota"><?= h(PainelFormato::plural($ag['com_orcamento'], 'orçamento enviado em aberto', 'orçamentos enviados em aberto')) ?></span>
      </div>
    </div>
  </section>

  <!-- Funil aberto -->
  <section class="rel-secao" aria-labelledby="relAbertas">
    <h3 class="rel-h" id="relAbertas"><span class="rel-num">03</span> Onde estão as oportunidades abertas?</h3>
    <p class="rel-fig-sub">Situação de agora: <?= h(PainelFormato::plural($ag['abertas'], 'oportunidade aberta', 'oportunidades abertas')) ?>, por etapa, com o valor dos orçamentos já enviados.</p>
    <?php if ($funis): ?>
    <div class="rel-colunas">
      <?php foreach ($funis as $nomeFunil => $etapas): $maxE = max(1, max(array_column($etapas, 'n'))); ?>
      <figure class="rel-fig">
        <figcaption class="rel-fig-titulo"><?= h($nomeFunil) ?></figcaption>
        <ul class="rel-ranking">
          <?php foreach ($etapas as $e): ?>
          <li><span class="rel-ranking-nome"><?= h($e['etapa']) ?></span><span class="rel-ranking-trilho"><span class="rel-ranking-barra" data-largura="<?= (int) round($e['n'] / $maxE * 100) ?>"></span></span><span class="rel-ranking-n"><?= h(PainelFormato::num($e['n'])) ?><?= $e['valor'] > 0 ? ' <small>' . h($moeda($e['valor'])) . '</small>' : '' ?></span></li>
          <?php endforeach; ?>
        </ul>
      </figure>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="rel-vazio"><i class="bi bi-inbox" aria-hidden="true"></i><p class="mb-0">Nenhuma oportunidade aberta agora.</p></div>
    <?php endif; ?>
  </section>

  <?php if ($gestor): ?>
  <!-- Equipe -->
  <section class="rel-secao" aria-labelledby="relEquipe">
    <h3 class="rel-h" id="relEquipe"><span class="rel-num">04</span> Equipe no mês</h3>
    <p class="rel-fig-sub">Vendas pela data da venda no mês; leads e tempo de resposta pelos leads que chegaram no mês; abertas e atrasadas de agora.</p>
    <?php if ($d['equipe']): ?>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Equipe no mês (role para o lado para ver todas as colunas)">
      <table class="table rel-tabela rel-tabela-equipe">
        <thead><tr><th scope="col">#</th><th scope="col">Vendedor</th><th scope="col" class="text-end">Vendas</th><th scope="col" class="text-end">Faturamento</th><th scope="col" class="text-end">Ticket médio</th><th scope="col" class="text-end">Leads</th><th scope="col" class="text-end">1ª resposta</th><th scope="col" class="text-end">No prazo</th><th scope="col" class="text-end">Em negociação</th><th scope="col" class="text-end">Atrasadas</th></tr></thead>
        <tbody>
        <?php foreach ($d['equipe'] as $i => $vd): ?>
          <tr>
            <td><span class="rel-posicao<?= $i < 3 && $vd['vendas'] > 0 ? ' rel-posicao-' . ($i + 1) : '' ?>"><?= $i + 1 ?></span></td>
            <th scope="row"><?= h($vd['nome']) ?></th>
            <td class="text-end"><?= h(PainelFormato::num($vd['vendas'])) ?></td>
            <td class="text-end fw-semibold"><?= h($moeda($vd['faturamento'])) ?></td>
            <td class="text-end"><?= h(PainelFormato::valor($vd['ticket'], 'moeda')) ?></td>
            <td class="text-end"><?= h(PainelFormato::num($vd['leads'])) ?></td>
            <td class="text-end"><?= h(PainelFormato::valor($vd['media'], 'min')) ?></td>
            <td class="text-end"><?= h(PainelFormato::valor($vd['no_prazo'], 'pct')) ?></td>
            <td class="text-end"><?= h($moeda($vd['em_negociacao'])) ?></td>
            <td class="text-end<?= $vd['atrasadas'] > 0 ? ' rel-texto-alerta fw-semibold' : '' ?>"><?= h(PainelFormato::num($vd['atrasadas'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="rel-vazio"><i class="bi bi-people" aria-hidden="true"></i><p class="mb-0">Nenhum vendedor com movimento no mês.</p></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <!-- Atendimento -->
  <section class="rel-secao" aria-labelledby="relAtend">
    <h3 class="rel-h" id="relAtend"><span class="rel-num"><?= $gestor ? '05' : '04' ?></span> Atendimento</h3>
    <div class="rel-grade rel-grade-3">
      <?= $kpi('Tempo médio da 1ª resposta', $c['at_resp_media'] ?? null, 'em horário comercial') ?>
      <?= $kpi('Respondidos em até ' . (int) $d['prazo'] . ' min', $c['at_no_prazo'] ?? null) ?>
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

  <footer class="rel-rodape">
    <p><strong>Como ler:</strong> vendas pela data da venda, sem canceladas e sem leads de teste. "Agora" é a situação neste momento e não muda com o mês escolhido. Setas comparam com <?= h(PainelFiltro::rotulo($f['ant_de'], $f['ant_ate'])) ?>.<?= $gestor ? '' : ' Você vê só os seus leads e a sua meta.' ?></p>
    <p class="mb-0">CRM Mobi Hauss · gerado em <?= h(data_br($geradoEm)) ?> (horário de Brasília)</p>
  </footer>
</article>
<script type="application/json" id="dadosRelatorio"><?= json_encode($graficos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

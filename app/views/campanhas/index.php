<?php
$moedaCent = static fn(int $c): string => moeda($c / 100);
$voltarUrl = $voltar;
$pctLeads = static function (int $leads, int $conversas): ?int {
    return $conversas > 0 ? (int) round(100 * $leads / $conversas) : null;
};
$seloConferencia = static function (int $leads, int $conversas) use ($pctLeads): string {
    $p = $pctLeads($leads, $conversas);
    if ($p === null) {
        return $leads > 0 ? '<span class="badge text-bg-secondary">sem conversas na Meta</span>' : '';
    }
    $classe = $p < 70 ? 'text-bg-warning' : ($p > 130 ? 'text-bg-info' : 'text-bg-success');
    return '<span class="badge ' . $classe . '">' . h($p . '% das conversas viraram lead') . '</span>';
};
$corStatus = ['ativo' => 'text-bg-success', 'pausado' => 'text-bg-secondary', 'arquivado' => 'text-bg-light border', 'sumido' => 'bg-body text-danger-emphasis border border-danger-subtle', 'outro' => 'text-bg-warning'];
$opcoesLinha = static function (?int $sel) use ($linhas): string {
    $h = '<option value="">Sem linha</option>';
    foreach ($linhas as $l) {
        $h .= '<option value="' . (int) $l['id'] . '"' . ((int) $l['id'] === (int) $sel ? ' selected' : '') . '>' . h($l['valor']) . '</option>';
    }
    return $h;
};
$metricas = static function (array $x) use ($seloConferencia): string {
    return '<dl class="metricas mb-0">'
        . '<div><dt>Investimento</dt><dd>' . h(moeda($x['investimento'])) . '</dd></div>'
        . '<div><dt>Conversas (Meta)</dt><dd>' . (int) $x['conversas'] . '</dd></div>'
        . '<div><dt>Leads no CRM</dt><dd>' . (int) $x['leads'] . '</dd></div>'
        . '</dl>';
};
$t = $arvore['total'];
$tf = $arvore['totalFiltrado'];
?>
<?php if (!$configurado): ?>
<div class="alert alert-info">O token da Meta ainda não foi configurado (<code>meta_ads.token</code> em <code>app/config.php</code>). Os números abaixo são os já gravados.
  <a class="link-alvo" href="<?= h(url('/configuracoes?aba=meta')) ?>">Ver Configurações &gt; Anúncios Meta</a></div>
<?php endif; ?>
<?php if ($alerta): ?>
<div class="alert alert-danger" role="alert">
  <strong><?= $alerta['tipo'] === 'permissao' ? 'Token sem permissão.' : 'Token da Meta com problema.' ?></strong>
  <?= h($alerta['msg']) ?> (desde <?= h(data_br($alerta['em'])) ?>). Os números não estão sendo atualizados.
  <a class="link-alvo" href="<?= h(url('/configuracoes?aba=meta')) ?>">Abrir Configurações &gt; Anúncios Meta</a>
</div>
<?php endif; ?>
<?php if ($pausadoAte): ?>
<div class="alert alert-warning">Limite de uso da Meta atingido: novas leituras a partir de <?= h(data_br($pausadoAte, 'H:i')) ?>.</div>
<?php endif; ?>
<?php if ($avisoPeriodo): ?><div class="alert alert-warning"><?= h($avisoPeriodo) ?></div><?php endif; ?>
<?php View::partial('meta_dias_sem_insights', ['faltam' => $diasSemInsights]); ?>

<form method="get" action="<?= h(url('/campanhas')) ?>" class="card card-body mb-3" role="search" aria-label="Filtrar campanhas">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="cDe">De</label>
      <input type="date" class="form-control" id="cDe" name="de" required value="<?= h($de) ?>">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="cAte">Até</label>
      <input type="date" class="form-control" id="cAte" name="ate" required value="<?= h($ate) ?>">
    </div>
    <div class="col-12 col-md-3 col-xl-3">
      <label class="form-label" for="cStatus">Status da campanha</label>
      <select class="form-select" id="cStatus" name="status">
        <?php foreach (MetaRepository::FILTROS_STATUS as $k => $rot): ?>
        <option value="<?= h($k) ?>"<?= $filtro === $k ? ' selected' : '' ?>><?= h($rot) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-3 col-xl-2">
      <button class="btn btn-primary w-100" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</button>
    </div>
  </div>
</form>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <p class="small text-body-secondary mb-0 flex-grow-1">
    <?php if ($ultimaSync): ?>
    Última sincronização: <?= h(data_br($ultimaSync['iniciado_em'])) ?> (<?= (int) $ultimaSync['ok'] ? 'ok' : 'com erro' ?>).
    <?php else: ?>Ainda não sincronizado.<?php endif; ?>
    <?php if ($insightsAte): ?>Dados da Meta até <?= h(date('d/m/Y', strtotime((string) $insightsAte))) ?>.<?php endif; ?>
    Datas no fuso da conta de anúncios (<?= h(ConfiguracoesController::rotuloFuso(fuso_exibicao()->getName())) ?>).
  </p>
  <form method="post" action="<?= h(url('/campanhas/sincronizar')) ?>" data-sincronizar>
    <?= Csrf::campo() ?>
    <input type="hidden" name="voltar" value="<?= h($voltarUrl) ?>">
    <button class="btn btn-outline-primary" type="submit"<?= $configurado ? '' : ' disabled' ?>><i class="bi bi-arrow-repeat" aria-hidden="true"></i><span data-rotulo>Sincronizar agora</span></button>
  </form>
</div>

<section aria-labelledby="tituloResumo" class="mb-3">
  <h2 class="visually-hidden" id="tituloResumo">Resumo do período</h2>
  <div class="row g-2">
    <div class="col-6 col-lg-3"><div class="card card-body h-100"><span class="small text-body-secondary">Investimento</span><strong class="fs-5" data-total-investimento><?= h($moedaCent($tf['investimento_cent'])) ?></strong></div></div>
    <div class="col-6 col-lg-3"><div class="card card-body h-100"><span class="small text-body-secondary">Conversas (Meta)</span><strong class="fs-5"><?= (int) $tf['conversas'] ?></strong></div></div>
    <div class="col-6 col-lg-3"><div class="card card-body h-100"><span class="small text-body-secondary">Leads no CRM (com campanha)</span><strong class="fs-5"><?= (int) $tf['leads'] ?></strong></div></div>
    <div class="col-6 col-lg-3"><div class="card card-body h-100"><span class="small text-body-secondary">Leads sem origem</span><a class="fs-5 fw-bold link-alvo" href="#sem-origem"><?= (int) $totalSemOrigem ?></a></div></div>
  </div>
  <?php if ($filtro !== 'todos'): ?>
  <p class="small text-body-secondary mt-2 mb-0">Filtro aplicado: <?= (int) $tf['campanhas'] ?> de <?= (int) $t['campanhas'] ?> campanhas. Total da conta no período: <?= h($moedaCent($t['investimento_cent'])) ?>.</p>
  <?php endif; ?>
</section>

<section aria-labelledby="tituloArvore" class="mb-4">
  <h2 class="h5" id="tituloArvore">Campanhas, conjuntos e anúncios</h2>
  <p class="small text-body-secondary">Conferência: "Conversas (Meta)" é o que a Meta contou como conversa iniciada; "Leads no CRM" são as oportunidades criadas no período com a campanha atribuída. Diferença grande indica lead sem origem ou conversa que não virou lead.</p>
  <?php if (!$arvore['campanhas']): ?>
  <div class="card card-body text-center text-body-secondary">
    <p class="mb-2">Nenhuma campanha<?= $filtro !== 'todos' ? ' com este filtro' : '' ?>.</p>
    <?php if ($configurado && $filtro === 'todos'): ?><p class="mb-0">Use "Sincronizar agora" para trazer as campanhas da Meta.</p><?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="arvore-campanhas">
  <?php foreach ($arvore['campanhas'] as $c): $cid = (string) $c['id']; ?>
    <details class="card mb-2 arvore-item" data-campanha="<?= h($cid) ?>">
      <summary class="card-body arvore-resumo">
        <span class="arvore-titulo">
          <span class="fw-semibold"><?= h($c['nome']) ?></span>
          <span class="badge <?= h($corStatus[$c['grupo']]) ?>"><?= h($c['status_rotulo']) ?></span>
          <?= $seloConferencia((int) $c['leads'], (int) $c['conversas']) ?>
        </span>
        <?= $metricas($c) ?>
      </summary>
      <div class="card-body border-top pt-3">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2 small">
          <?php if ($c['objetivo']): ?><span class="text-body-secondary">Objetivo: <?= h($c['objetivo']) ?></span><?php endif; ?>
          <span class="text-body-secondary">ID <?= h($cid) ?></span>
          <a class="link-alvo" href="<?= h(MetaAdsConfig::linkGerenciador('campanha', $cid)) ?>" target="_blank" rel="noopener">Abrir no Gerenciador de Anúncios <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden"> (abre em nova aba)</span></a>
        </div>
        <form method="post" action="<?= h(url('/campanhas/salvar')) ?>" class="row g-2 align-items-end mb-3" data-form-campanha>
          <?= Csrf::campo() ?>
          <input type="hidden" name="nivel" value="campanha">
          <input type="hidden" name="id" value="<?= h($cid) ?>">
          <input type="hidden" name="voltar" value="<?= h($voltarUrl) ?>">
          <div class="col-12 col-md-4">
            <label class="form-label" for="cl<?= h($cid) ?>">Linha associada</label>
            <select class="form-select" id="cl<?= h($cid) ?>" name="linha_id"><?= $opcoesLinha($c['linha_id'] !== null ? (int) $c['linha_id'] : null) ?></select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="cf<?= h($cid) ?>">Frase inicial (atribuição sem clique no anúncio)</label>
            <input class="form-control" id="cf<?= h($cid) ?>" name="frase_inicial" maxlength="255" value="<?= h($c['frase_inicial']) ?>" aria-describedby="cfa<?= h($cid) ?>" data-frase>
            <div class="form-text" id="cfa<?= h($cid) ?>">Use a mensagem pronta do anúncio, diferente por campanha; nunca uma saudação genérica. Mínimo de 3 palavras ou 15 letras e números. Vazio = sem frase.</div>
          </div>
          <div class="col-12 col-md-2">
            <button class="btn btn-primary w-100" type="submit">Salvar</button>
          </div>
        </form>

        <?php if (!$c['filhos']): ?>
        <p class="small text-body-secondary mb-0">Nenhum conjunto sincronizado nesta campanha.</p>
        <?php endif; ?>
        <?php foreach ($c['filhos'] as $j): $jid = (string) $j['id']; ?>
        <details class="arvore-sub mb-2">
          <summary class="arvore-resumo">
            <span class="arvore-titulo">
              <span class="small text-body-secondary">Conjunto</span>
              <span class="fw-semibold"><?= h($j['nome']) ?></span>
              <span class="badge <?= h($corStatus[$j['grupo']]) ?>"><?= h($j['status_rotulo']) ?></span>
            </span>
            <?= $metricas($j) ?>
          </summary>
          <div class="pt-2">
            <div class="d-flex flex-wrap gap-2 align-items-end mb-2">
              <form method="post" action="<?= h(url('/campanhas/salvar')) ?>" class="d-flex flex-wrap gap-2 align-items-end">
                <?= Csrf::campo() ?>
                <input type="hidden" name="nivel" value="conjunto">
                <input type="hidden" name="id" value="<?= h($jid) ?>">
                <input type="hidden" name="voltar" value="<?= h($voltarUrl) ?>">
                <div>
                  <label class="form-label small mb-1" for="jl<?= h($jid) ?>">Linha do conjunto</label>
                  <select class="form-select" id="jl<?= h($jid) ?>" name="linha_id"><?= $opcoesLinha($j['linha_id'] !== null ? (int) $j['linha_id'] : null) ?></select>
                </div>
                <button class="btn btn-outline-primary" type="submit">Salvar linha</button>
              </form>
              <a class="link-alvo small" href="<?= h(MetaAdsConfig::linkGerenciador('conjunto', $jid)) ?>" target="_blank" rel="noopener">Gerenciador <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden"> (abre em nova aba)</span></a>
            </div>
            <?php if (!$j['filhos']): ?><p class="small text-body-secondary mb-0">Nenhum anúncio sincronizado.</p><?php endif; ?>
            <ul class="list-unstyled mb-0">
              <?php foreach ($j['filhos'] as $a): $aid = (string) $a['id']; ?>
              <li class="arvore-anuncio">
                <div class="arvore-titulo">
                  <span class="small text-body-secondary">Anúncio</span>
                  <span><?= h($a['nome']) ?></span>
                  <span class="badge <?= h($corStatus[$a['grupo']]) ?>"><?= h($a['status_rotulo']) ?></span>
                  <a class="link-alvo small" href="<?= h(MetaAdsConfig::linkGerenciador('anuncio', $aid)) ?>" target="_blank" rel="noopener">Gerenciador <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden"> (abre em nova aba)</span></a>
                </div>
                <?= $metricas($a) ?>
                <form method="post" action="<?= h(url('/campanhas/salvar')) ?>" class="d-flex flex-wrap gap-2 align-items-end mt-1">
                  <?= Csrf::campo() ?>
                  <input type="hidden" name="nivel" value="anuncio">
                  <input type="hidden" name="id" value="<?= h($aid) ?>">
                  <input type="hidden" name="voltar" value="<?= h($voltarUrl) ?>">
                  <div>
                    <label class="form-label small mb-1" for="al<?= h($aid) ?>">Linha do anúncio</label>
                    <select class="form-select" id="al<?= h($aid) ?>" name="linha_id"><?= $opcoesLinha($a['linha_id'] !== null ? (int) $a['linha_id'] : null) ?></select>
                  </div>
                  <button class="btn btn-outline-primary" type="submit">Salvar linha</button>
                </form>
              </li>
              <?php endforeach; ?>
            </ul>
          </div>
        </details>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; ?>
  </div>
  <?php if ($arvore['campanhas']): ?>
  <p class="fw-semibold mt-2 mb-0" data-soma-campanhas>Soma das campanhas exibidas: <?= h($moedaCent($tf['investimento_cent'])) ?> · <?= (int) $tf['conversas'] ?> conversas · <?= (int) $tf['leads'] ?> leads</p>
  <?php endif; ?>
</section>

<section aria-labelledby="tituloSemOrigem" id="sem-origem" class="mb-4">
  <h2 class="h5" id="tituloSemOrigem">Leads sem origem no período (<?= (int) $totalSemOrigem ?>)</h2>
  <p class="small text-body-secondary">Oportunidades criadas no período sem campanha. As que têm só o ID do anúncio são resolvidas sozinhas a cada 5 minutos quando a Meta reconhece o anúncio; as que continuam aqui precisam de correção. Escolha a campanha <strong>ou</strong> informe o ID do anúncio (que traz conjunto e campanha), não os dois. A correção fica na auditoria.</p>
  <?php if ($semOrigem): ?>
  <template id="tplCampanhas"><?php foreach ($campanhasSel as $cs): ?><option value="<?= h($cs['id']) ?>"><?= h($cs['nome']) ?></option><?php endforeach; ?></template>
  <?php endif; ?>
  <?php if (!$semOrigem): ?>
  <div class="card card-body text-body-secondary">Nenhum lead sem origem neste período.</div>
  <?php endif; ?>
  <ul class="list-unstyled mb-0" data-lista-sem-origem>
    <?php foreach ($semOrigem as $l): $lid = (int) $l['id']; ?>
    <li class="card card-body mb-2" data-sem-origem="<?= $lid ?>">
      <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <a class="fw-semibold link-alvo" href="<?= h(url('/oportunidades/' . $lid)) ?>"><?= h($l['contato']) ?></a>
        <span class="small text-body-secondary"><?= h(data_br($l['criado_em'])) ?></span>
        <?php if ($l['origem']): ?><span class="badge text-bg-light border"><?= h($l['origem']) ?></span><?php endif; ?>
        <?php if ((int) $l['tem_conversa']): ?><span class="badge text-bg-success">WhatsApp</span><?php endif; ?>
        <?php if ($l['anuncio_id']): ?><span class="badge text-bg-warning">Anúncio <?= h($l['anuncio_id']) ?> sem campanha</span><?php endif; ?>
      </div>
      <form method="post" action="<?= h(url('/oportunidades/' . $lid . '/atribuicao')) ?>" class="row g-2 align-items-end" data-atribuir data-excludente>
        <?= Csrf::campo() ?>
        <input type="hidden" name="voltar" value="<?= h($voltarUrl . '#sem-origem') ?>">
        <div class="col-12 col-md-5">
          <label class="form-label small mb-1" for="ac<?= $lid ?>">Campanha</label>
          <select class="form-select" id="ac<?= $lid ?>" name="campanha_id" data-campanhas data-excl>
            <option value="">Escolha…</option>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label small mb-1" for="aa<?= $lid ?>">ou ID do anúncio</label>
          <input class="form-control" id="aa<?= $lid ?>" name="anuncio_id" inputmode="numeric" maxlength="32" pattern="\d{1,32}" autocomplete="off" data-excl>
        </div>
        <div class="col-12 col-md-3">
          <button class="btn btn-primary w-100" type="submit">Atribuir</button>
        </div>
        <p class="col-12 small mb-0" data-mensagem data-excl-aviso role="status"></p>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php View::partial('paginacao', ['total' => $totalSemOrigem, 'pagina' => $pagina, 'porPagina' => 30, 'baseUrl' => url('/campanhas?' . $qs . '&')]); ?>
</section>

<?php
$corStatus = [
    'pendente' => 'text-bg-info', 'enviando' => 'text-bg-primary', 'enviado' => 'text-bg-success', 'falhou' => 'text-bg-danger', 'sem_ctwa_clid' => 'text-bg-secondary',
    'expirado' => 'text-bg-warning', 'teste' => 'text-bg-light border', 'desfeito' => 'text-bg-light border', 'desligado' => 'text-bg-light border',
    'anterior' => 'text-bg-light border',
];
$voltar = '/conversoes' . ($qs !== '' ? '?' . $qs : '') . ($pagina > 1 ? ($qs !== '' ? '&' : '?') . 'p=' . (int) $pagina : '');
$seloStatus = static fn(string $s): string => '<span class="badge ' . ($corStatus[$s] ?? 'text-bg-secondary') . '">' . h(Conversoes::STATUS[$s] ?? $s) . '</span>';
$valorDe = static fn(array $i): string => $i['valor'] !== null ? moeda($i['valor']) : '—';
$nomeOp = static fn(array $i): string => $i['oportunidade_id'] ? '#' . (int) $i['oportunidade_id'] . ' · ' . (string) ($i['contato_nome'] ?? '') : 'Oportunidade apagada';
$resposta = static function (array $i): string {
    if ((string) $i['resposta'] === '' && (string) $i['motivo'] === '') {
        return '';
    }
    $h = '';
    if ((string) $i['motivo'] !== '') {
        $h .= '<span class="d-block small cv-motivo">' . h((string) $i['motivo']) . '</span>';
    }
    if ((string) $i['resposta'] !== '') {
        $h .= '<details class="cv-resposta"><summary>Resposta da API</summary><pre>' . h((string) $i['resposta']) . '</pre></details>';
    }
    return $h;
};
$botaoReenviar = static function (array $i) use ($voltar): string {
    if ($i['status'] !== 'falhou') {
        return '';
    }
    return '<form method="post" action="' . h(url('/conversoes/' . (int) $i['id'] . '/reenviar')) . '" class="d-inline">' . Csrf::campo()
        . '<input type="hidden" name="voltar" value="' . h($voltar) . '">'
        . '<button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>Reenviar</button></form>';
};
?>
<?php if ($alerta): ?>
<div class="alert <?= $alerta['tipo'] === 'limite' ? 'alert-warning' : 'alert-danger' ?>" role="alert">
  <strong><?= h(['token' => 'O token foi recusado pela Meta.', 'permissao' => 'O token não tem permissão para este dataset.', 'config' => 'Configuração incompleta.', 'limite' => 'Limite de uso da Meta.'][$alerta['tipo']] ?? 'Aviso da Meta.') ?></strong>
  <?= h($alerta['msg']) ?> (desde <?= h(data_br($alerta['em'])) ?>).
  <?php if (in_array($alerta['tipo'], ['token', 'permissao'], true)): ?><span class="d-block small mt-1">Depois de trocar o token em app/config.php, este aviso some na próxima execução do cron (até 5 minutos).</span><?php endif; ?>
</div>
<?php elseif ($erroConfig): ?>
<div class="alert alert-info">Envio ainda não configurado: <?= h($erroConfig) ?> Os eventos ficam na fila sem gastar tentativas.
  <a class="link-alvo" href="<?= h(url('/configuracoes?aba=conversoes')) ?>">Configurações &gt; Conversões</a></div>
<?php endif; ?>
<?php if ($pausadoAte): ?>
<div class="alert alert-warning">Envios pausados pelo limite de uso da Meta até <?= h(data_br($pausadoAte, 'H:i')) ?>.</div>
<?php endif; ?>
<?php if ($codigoTeste !== ''): ?>
<div class="alert alert-warning" role="status"><strong>Modo teste ligado.</strong> Todos os eventos vão com o código <code><?= h($codigoTeste) ?></code> (e os leads de teste também são enviados). Apague o código ao terminar a conferência no Gerenciador de Eventos.</div>
<?php endif; ?>
<?php if ($avisoPeriodo): ?><div class="alert alert-warning"><?= h($avisoPeriodo) ?></div><?php endif; ?>

<form method="get" action="<?= h(url('/conversoes')) ?>" class="card card-body mb-3" role="search" aria-label="Filtrar eventos">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="cvDe">De</label>
      <input type="date" class="form-control" id="cvDe" name="de" required value="<?= h($de) ?>">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="cvAte">Até</label>
      <input type="date" class="form-control" id="cvAte" name="ate" required value="<?= h($ate) ?>">
    </div>
    <div class="col-12 col-md-3 col-xl-3">
      <label class="form-label" for="cvEvento">Evento</label>
      <select class="form-select" id="cvEvento" name="evento">
        <option value="">Todos</option>
        <?php foreach (Conversoes::EVENTOS as $k => $e): ?>
        <option value="<?= h($k) ?>"<?= $evento === $k ? ' selected' : '' ?>><?= h($e['rotulo'] . ' (' . $mapa[$k]['nome'] . ')') ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-3 col-xl-3">
      <label class="form-label" for="cvStatus">Status</label>
      <select class="form-select" id="cvStatus" name="status">
        <option value="">Todos</option>
        <?php foreach (Conversoes::STATUS as $k => $r): ?>
        <option value="<?= h($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= h($r) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-xl-2 d-flex gap-2">
      <button class="btn btn-primary flex-grow-1" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i>Filtrar</button>
      <?php if ($filtrado): ?><a class="btn btn-outline-secondary" href="<?= h(url('/conversoes')) ?>">Limpar</a><?php endif; ?>
    </div>
  </div>
</form>

<section aria-labelledby="tituloTotais" class="mb-3">
  <h2 class="h6" id="tituloTotais">Totais do período<?= $evento !== '' ? ' — ' . h(Conversoes::EVENTOS[$evento]['rotulo']) : '' ?></h2>
  <dl class="cv-totais mb-1">
    <?php foreach (['enviado' => 'Enviados', 'falhou' => 'Falhos', 'sem_ctwa_clid' => 'Sem ctwa_clid', 'expirado' => 'Expirados', 'pendente' => 'Na fila', 'enviando' => 'Enviando agora', 'teste' => 'Leads de teste'] as $k => $r): ?>
    <div><dt><?= h($r) ?></dt><dd><?= (int) $totais[$k] ?></dd></div>
    <?php endforeach; ?>
  </dl>
  <p class="small text-body-secondary mb-0">Período pela data do evento (<?= h(ConfiguracoesController::rotuloFuso(fuso_exibicao()->getName())) ?>).
    <?= $ultimoEnvio ? 'Último envio: ' . h(data_br($ultimoEnvio)) . '.' : 'Nenhum envio feito ainda.' ?>
    <?= $cronUltimo ? 'Última execução do cron: ' . h(data_br($cronUltimo)) . '.' : '<strong>O cron ainda não rodou.</strong>' ?></p>
</section>

<div class="row g-3 mb-3">
  <div class="col-12 col-xl-7">
    <section class="card h-100" aria-labelledby="tituloVendas">
      <div class="card-body">
        <h2 class="h6" id="tituloVendas">Vendas de anúncio e objetivo das campanhas</h2>
        <?php if ($vendas['total'] === 0): ?>
        <p class="small mb-2">Nenhuma venda de lead de anúncio (com ctwa_clid) no período.</p>
        <?php else: ?>
        <p class="mb-1"><?= (int) $vendas['no_prazo'] ?> de <?= (int) $vendas['total'] ?> venda(s) de anúncio (<?= (int) $vendas['pct'] ?>%) foram fechadas em até <?= (int) $vendas['prazo'] ?> dias da conversa.</p>
        <?php endif; ?>
        <p class="mb-2"><strong><?= (int) $vendas['expiradas'] ?></strong> venda(s) expiraram na fila (mais de <?= (int) $vendas['prazo'] ?> dias entre a venda e o envio) e não foram enviadas à Meta.</p>
        <?php if ($vendas['total'] > 0 && $vendas['purchase_ok']): ?>
        <p class="small mb-0"><span class="badge text-bg-success">Purchase pode ser o objetivo</span> A maioria das vendas cabe no prazo. Mesmo assim, para planejados acompanhe também QualifiedLead e InitiateCheckout.</p>
        <?php else: ?>
        <p class="small mb-0"><span class="badge text-bg-warning">Recomendação</span> Otimize as campanhas de planejados por <strong>QualifiedLead</strong> ou <strong>InitiateCheckout</strong>.
          Deixe Purchase como objetivo só se a maioria das vendas couber no prazo de <?= (int) $vendas['prazo'] ?> dias.</p>
        <?php endif; ?>
        <p class="small text-body-secondary mt-2 mb-0">A janela de atribuição da Meta para o ctwa_clid não está publicada; o prazo de <?= (int) $vendas['prazo'] ?> dias é o limite de antiguidade do evento aceito pela API.</p>
      </div>
    </section>
  </div>
  <div class="col-12 col-xl-5">
    <form method="post" action="<?= h(url('/conversoes/teste')) ?>" class="card h-100">
      <?= Csrf::campo() ?>
      <input type="hidden" name="voltar" value="<?= h($voltar) ?>">
      <div class="card-body">
        <h2 class="h6">Modo teste (Testar eventos da Meta)</h2>
        <label class="form-label" for="cvCodigo">Código de teste (test_event_code)</label>
        <input class="form-control" id="cvCodigo" name="test_event_code" maxlength="60" autocomplete="off" spellcheck="false" pattern="[A-Za-z0-9_\-]{1,60}"
               value="<?= h($codigoTeste) ?>" placeholder="Ex.: TEST12345" aria-describedby="cvCodigoAjuda">
        <div class="form-text" id="cvCodigoAjuda">Copie do Gerenciador de Eventos &gt; dataset &gt; Testar eventos. Vazio = produção (leads de teste nunca são enviados).</div>
      </div>
      <div class="card-footer bg-transparent">
        <button class="btn btn-primary" type="submit">Salvar código</button>
      </div>
    </form>
  </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h2 class="h6 mb-0">Eventos</h2>
  <span class="text-body-secondary"><?= (int) $total ?> evento(s)</span>
</div>
<?php if (!$itens): ?>
<div class="card"><div class="card-body text-center text-body-secondary py-5">
  <?= $filtrado ? 'Nenhum evento com esses filtros.' : 'Nenhum evento no período. Eles aparecem quando um lead é criado ou muda de etapa.' ?>
</div></div>
<?php else: ?>
<!-- Celular: cartões -->
<ul class="list-group d-lg-none">
  <?php foreach ($itens as $i): ?>
  <li class="list-group-item">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
      <?= $seloStatus($i['status']) ?>
      <strong><?= h((string) $i['evento']) ?></strong>
      <?php if ((int) $i['is_teste']): ?><span class="badge text-bg-warning">Teste</span><?php endif; ?>
      <?php if ($i['test_event_code']): ?><span class="badge text-bg-light border">com código de teste</span><?php endif; ?>
    </div>
    <?php if ($i['oportunidade_id']): ?>
    <a class="link-alvo text-break" href="<?= h(url('/oportunidades/' . (int) $i['oportunidade_id'])) ?>"><?= h($nomeOp($i)) ?></a>
    <?php else: ?><span class="d-block"><?= h($nomeOp($i)) ?></span><?php endif; ?>
    <span class="d-block small">Valor: <?= h($valorDe($i)) ?> · Evento em <?= h(data_br($i['event_time'])) ?> · Tentativas: <?= (int) $i['tentativas'] ?></span>
    <?php if ($i['status'] === 'pendente' && $i['proxima_tentativa_em']): ?><span class="d-block small">Próxima tentativa: <?= h(data_br($i['proxima_tentativa_em'])) ?></span><?php endif; ?>
    <?= $resposta($i) ?>
    <?= $botaoReenviar($i) ?>
  </li>
  <?php endforeach; ?>
</ul>

<!-- Computador: tabela -->
<div class="table-responsive d-none d-lg-block">
  <table class="table align-middle bg-white mb-0">
    <thead><tr>
      <th scope="col">Evento em</th><th scope="col">Oportunidade</th><th scope="col">Evento</th><th scope="col" class="text-end">Valor</th>
      <th scope="col">Status</th><th scope="col" class="text-center">Tentativas</th><th scope="col">Resposta da API</th><th scope="col"><span class="visually-hidden">Ações</span></th>
    </tr></thead>
    <tbody>
    <?php foreach ($itens as $i): ?>
      <tr>
        <td class="text-nowrap"><?= h(data_br($i['event_time'])) ?></td>
        <td>
          <?php if ($i['oportunidade_id']): ?>
          <a class="link-alvo" href="<?= h(url('/oportunidades/' . (int) $i['oportunidade_id'])) ?>"><?= h($nomeOp($i)) ?></a>
          <?php else: ?><?= h($nomeOp($i)) ?><?php endif; ?>
          <?php if ((int) $i['is_teste']): ?><span class="badge text-bg-warning ms-1">Teste</span><?php endif; ?>
        </td>
        <td><?= h((string) $i['evento']) ?><span class="d-block small text-body-secondary"><?= h(Conversoes::EVENTOS[$i['chave']]['rotulo'] ?? '') ?></span></td>
        <td class="text-end text-nowrap"><?= h($valorDe($i)) ?></td>
        <td><?= $seloStatus($i['status']) ?><?php if ($i['test_event_code']): ?><span class="d-block small text-body-secondary">com código de teste</span><?php endif; ?>
          <?php if ($i['status'] === 'pendente' && $i['proxima_tentativa_em']): ?><span class="d-block small text-body-secondary">próxima: <?= h(data_br($i['proxima_tentativa_em'], 'd/m H:i')) ?></span><?php endif; ?></td>
        <td class="text-center"><?= (int) $i['tentativas'] ?></td>
        <td><?= $resposta($i) ?></td>
        <td class="text-end"><?= $botaoReenviar($i) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php View::partial('paginacao', ['total' => $total, 'pagina' => $pagina, 'porPagina' => $porPagina, 'baseUrl' => url('/conversoes') . '?' . $qs . ($qs !== '' ? '&' : '')]); ?>
<?php endif; ?>

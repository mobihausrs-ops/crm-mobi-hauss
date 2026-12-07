<?php
$filtrosAtivos = array_filter($f, static fn($v) => $v !== '');
$query = http_build_query($filtrosAtivos);
$qualificadoTxt = static fn($q) => $q === null ? 'Não avaliado' : ((int) $q ? 'Sim' : 'Não');
?>
<?php View::partial('abas_leads', ['ativa' => 'leads']); ?>
<?php if ($f['alerta'] !== ''): ?>
<div class="alert <?= $f['alerta'] === 'sem_atendimento' ? 'alert-danger' : 'alert-warning' ?> d-flex flex-wrap align-items-center gap-2">
  <span class="flex-grow-1"><?= $f['alerta'] === 'sem_atendimento'
      ? 'Mostrando os leads sem atendimento há mais de ' . Automacoes::minutosAlerta() . ' min de expediente. Registre uma anotação na ficha para marcar a resposta.'
      : 'Mostrando as oportunidades paradas na mesma etapa além do prazo (Configurações &gt; Automações).' ?></span>
  <a class="btn btn-outline-secondary" href="<?= h(url('/leads')) ?>">Ver todos</a>
</div>
<?php endif; ?>
<form method="get" action="<?= h(url('/leads')) ?>" class="card card-body mb-3" role="search">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-4 col-xl-3">
      <label class="form-label" for="lq">Buscar</label>
      <input class="form-control" id="lq" name="q" maxlength="100" placeholder="Nome, WhatsApp ou e-mail" value="<?= h($f['q']) ?>">
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lFunil">Funil</label>
      <select class="form-select" id="lFunil" name="funil" data-limpa-etapa="#lEtapa">
        <option value="">Todos</option>
        <?php foreach ($funis as $fu): ?><option value="<?= (int) $fu['id'] ?>"<?= $f['funil'] === (string) $fu['id'] ? ' selected' : '' ?>><?= h($fu['nome']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lEtapa">Etapa</label>
      <select class="form-select" id="lEtapa" name="etapa"<?= $f['funil'] === '' ? ' disabled aria-describedby="lEtapaAjuda"' : '' ?>>
        <option value="">Todas</option>
        <?php foreach ($etapas as $e): ?><option value="<?= (int) $e['id'] ?>"<?= $f['etapa'] === (string) $e['id'] ? ' selected' : '' ?>><?= h($e['nome']) ?></option><?php endforeach; ?>
      </select>
      <?php if ($f['funil'] === ''): ?><div class="form-text" id="lEtapaAjuda">Escolha o funil e filtre.</div><?php endif; ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lLinha">Linha</label>
      <select class="form-select" id="lLinha" name="linha"><?php View::partial('opcoes', ['itens' => $linhas, 'sel' => $f['linha'], 'vazio' => 'Todas']); ?></select>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lOrigem">Origem</label>
      <select class="form-select" id="lOrigem" name="origem"><?php View::partial('opcoes', ['itens' => $origens, 'sel' => $f['origem'], 'vazio' => 'Todas']); ?></select>
    </div>
    <div class="col-12 col-md-4 col-xl-3">
      <label class="form-label" for="lCampanha">Campanha</label>
      <select class="form-select" id="lCampanha" name="campanha">
        <option value="">Todas</option>
        <?php foreach ($campanhas as $cp): ?><option value="<?= h($cp['id']) ?>"<?= $f['campanha'] === (string) $cp['id'] ? ' selected' : '' ?>><?= h($cp['nome']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lDe">Criado de</label>
      <input type="date" class="form-control" id="lDe" name="de" value="<?= h($f['de']) ?>">
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lAte">até</label>
      <input type="date" class="form-control" id="lAte" name="ate" value="<?= h($f['ate']) ?>">
    </div>
    <div class="col-6 col-md-4 col-xl-2">
      <label class="form-label" for="lQual">Qualificado</label>
      <select class="form-select" id="lQual" name="qualificado">
        <?php foreach (['' => 'Todos', '1' => 'Sim', '0' => 'Não', 'nao_avaliado' => 'Não avaliado'] as $v => $r): ?>
        <option value="<?= h($v) ?>"<?= $f['qualificado'] === (string) $v ? ' selected' : '' ?>><?= h($r) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <input type="hidden" name="vendedor" value="<?= h($f['vendedor']) ?>">
    <?php if ($f['alerta'] !== ''): ?><input type="hidden" name="alerta" value="<?= h($f['alerta']) ?>"><?php endif; ?>
    <div class="col-6 col-md-4 col-xl-2">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" id="lTestes" name="so_testes" value="1"<?= $f['so_testes'] === '1' ? ' checked' : '' ?>>
        <label class="form-check-label" for="lTestes">Só leads de teste</label>
      </div>
    </div>
    <div class="col-12 d-flex flex-wrap gap-2">
      <button class="btn btn-primary" type="submit">Filtrar</button>
      <?php if ($filtrosAtivos): ?><a class="btn btn-outline-secondary" href="<?= h(url('/leads')) ?>">Limpar</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <span class="text-body-secondary"><?= (int) $total ?> lead(s)</span>
  <a class="btn btn-outline-primary" href="<?= h(url('/leads/exportar') . ($query !== '' ? '?' . $query : '')) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Exportar CSV (Excel)</a>
</div>

<?php if (!$leads): ?>
<div class="card"><div class="card-body text-center text-body-secondary py-5">
  <?= $filtrosAtivos ? 'Nenhum lead encontrado com esses filtros.' : 'Nenhum lead ainda. Use "Nova oportunidade" no topo da tela.' ?>
</div></div>
<?php else: ?>
<!-- Celular: cartões -->
<ul class="list-group d-lg-none">
  <?php foreach ($leads as $l): ?>
  <li class="list-group-item">
    <a class="d-flex align-items-center gap-2 text-decoration-none text-reset link-linha" href="<?= h(url('/oportunidades/' . (int) $l['id'])) ?>">
      <span class="flex-grow-1 text-break">
        <span class="fw-semibold"><?= h($l['contato_nome']) ?></span>
        <?php if ((int) $l['is_teste']): ?><span class="badge text-bg-warning ms-1">Teste</span><?php endif; ?>
        <span class="d-block small"><?= h($l['funil']) ?> · <?= h($l['etapa']) ?></span>
        <span class="d-block small text-body-secondary"><?= h(trim(($l['linha'] ?? '') . ' · ' . ($l['origem'] ?? ''), ' ·')) ?><?= $l['cidade'] ? ' · ' . h($l['cidade']) : '' ?> · <?= h(data_br($l['criado_em'], 'd/m/Y')) ?></span>
      </span>
      <i class="bi bi-chevron-right text-body-secondary" aria-hidden="true"></i>
    </a>
  </li>
  <?php endforeach; ?>
</ul>

<!-- Computador: tabela -->
<div class="table-responsive d-none d-lg-block">
  <table class="table table-hover align-middle bg-white mb-0">
    <thead><tr>
      <th scope="col">Criado</th><th scope="col">Nome</th><th scope="col">Funil · Etapa</th><th scope="col">Linha</th>
      <th scope="col">Origem</th><th scope="col">Campanha</th><th scope="col">Qualificado</th><th scope="col" class="text-end">Valor</th>
    </tr></thead>
    <tbody>
    <?php foreach ($leads as $l):
        $valor = in_array($l['etapa_tipo'], ['ganho', 'cancelado'], true) ? $l['valor_venda'] : $l['valor_orcamento']; ?>
      <tr>
        <td class="text-nowrap"><?= h(data_br($l['criado_em'], 'd/m/Y')) ?></td>
        <td>
          <a class="link-alvo" href="<?= h(url('/oportunidades/' . (int) $l['id'])) ?>"><?= h($l['contato_nome']) ?></a>
          <?php if ((int) $l['is_teste']): ?><span class="badge text-bg-warning ms-1">Teste</span><?php endif; ?>
          <div class="small text-body-secondary"><?= h(Telefone::formatar($l['whatsapp'])) ?><?= $l['cidade'] ? ' · ' . h($l['cidade']) : '' ?></div>
        </td>
        <td><?= h($l['funil']) ?> · <?= h($l['etapa']) ?></td>
        <td><?= h($l['linha'] ?? '') ?></td>
        <td><?= h($l['origem'] ?? '') ?><?= $l['anuncio_id'] ? ' <span class="badge text-bg-primary">Anúncio</span>' : '' ?></td>
        <td><?= h($l['campanha'] ?? '') ?></td>
        <td><?= h($qualificadoTxt($l['qualificado'])) ?></td>
        <td class="text-end text-nowrap"><?= $valor !== null ? h(moeda($valor)) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php View::partial('paginacao', ['total' => $total, 'pagina' => $pagina, 'porPagina' => $porPagina, 'baseUrl' => url('/leads') . '?' . $query . ($query !== '' ? '&' : '')]); ?>
<?php endif; ?>

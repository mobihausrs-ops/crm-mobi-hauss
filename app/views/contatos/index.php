<?php View::partial('abas_leads', ['ativa' => 'contatos']); ?>
<form method="get" action="<?= h(url('/contatos')) ?>" class="row g-2 align-items-end mb-3" role="search">
  <div class="col-12 col-md-5">
    <label class="form-label" for="q">Buscar</label>
    <input class="form-control" id="q" name="q" maxlength="100" placeholder="Nome, WhatsApp ou e-mail" value="<?= h($f['q']) ?>">
  </div>
  <div class="col-7 col-md-3">
    <label class="form-label" for="cidade">Cidade</label>
    <select class="form-select" id="cidade" name="cidade">
      <option value="">Todas</option>
      <?php foreach ($cidades as $c): ?>
      <option<?= $f['cidade'] === $c['cidade'] ? ' selected' : '' ?>><?= h($c['cidade']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-5 col-md-2">
    <div class="form-check">
      <input class="form-check-input" type="checkbox" id="recorrente" name="recorrente" value="1"<?= $f['recorrente'] === '1' ? ' checked' : '' ?>>
      <label class="form-check-label" for="recorrente">Recorrentes</label>
    </div>
  </div>
  <div class="col-12 col-md-2 d-flex gap-2">
    <button class="btn btn-primary flex-grow-1" type="submit">Filtrar</button>
  </div>
</form>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <span class="text-body-secondary"><?= (int) $total ?> contato(s)</span>
  <a class="btn btn-outline-primary" href="<?= h(url('/contatos/novo')) ?>"><i class="bi bi-person-plus" aria-hidden="true"></i> Novo contato</a>
</div>

<?php if (!$contatos): ?>
<div class="card"><div class="card-body text-center text-body-secondary py-5">
  <?= $f['q'] !== '' || $f['cidade'] !== '' || $f['recorrente'] !== '' ? 'Nenhum contato encontrado com esses filtros.' : 'Nenhum contato cadastrado ainda. Use "Nova oportunidade" ou "Novo contato".' ?>
</div></div>
<?php else: ?>
<ul class="list-group">
  <?php foreach ($contatos as $c): ?>
  <li class="list-group-item">
    <a class="d-flex flex-wrap align-items-center gap-2 text-decoration-none text-reset link-linha" href="<?= h(url('/contatos/' . (int) $c['id'])) ?>">
      <span class="flex-grow-1">
        <span class="fw-semibold"><?= h($c['nome']) ?></span>
        <?php if ((int) $c['cliente_recorrente']): ?><span class="badge text-bg-info ms-1">Recorrente</span><?php endif; ?>
        <span class="d-block small text-body-secondary"><?= h(Telefone::formatar($c['whatsapp'])) ?><?= $c['cidade'] ? ' · ' . h($c['cidade']) . ($c['uf'] ? '/' . h($c['uf']) : '') : '' ?></span>
      </span>
      <span class="small text-body-secondary"><?= (int) $c['qtd_oportunidades'] ?> oportunidade(s)</span>
      <i class="bi bi-chevron-right text-body-secondary" aria-hidden="true"></i>
    </a>
  </li>
  <?php endforeach; ?>
</ul>
<?php View::partial('paginacao', ['total' => $total, 'pagina' => $pagina, 'porPagina' => $porPagina, 'baseUrl' => url('/contatos') . '?' . http_build_query(array_filter($f)) . (array_filter($f) ? '&' : '')]); ?>
<?php endif; ?>

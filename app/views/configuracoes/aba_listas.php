<div class="row g-3">
  <div class="col-12 col-lg-3">
    <label class="form-label d-lg-none" for="seletorLista">Lista</label>
    <select class="form-select d-lg-none" id="seletorLista" data-navegar>
      <?php foreach (ListaRepository::TIPOS as $t => $rotulo): ?>
      <option value="<?= h(url('/configuracoes?aba=listas&tipo=' . $t)) ?>"<?= $t === $tipo ? ' selected' : '' ?>><?= h($rotulo) ?></option>
      <?php endforeach; ?>
    </select>
    <div class="list-group d-none d-lg-block">
      <?php foreach (ListaRepository::TIPOS as $t => $rotulo): ?>
      <a class="list-group-item list-group-item-action<?= $t === $tipo ? ' active' : '' ?>" href="<?= h(url('/configuracoes?aba=listas&tipo=' . $t)) ?>"<?= $t === $tipo ? ' aria-current="true"' : '' ?>><?= h($rotulo) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-12 col-lg-9">
    <h2 class="h6"><?= h(ListaRepository::TIPOS[$tipo]) ?></h2>
    <p class="small text-body-secondary">Arraste pela alça ou use as setas para mudar a ordem (salva sozinho). Itens já usados não são apagados: desative para esconder dos formulários.</p>

    <form method="post" action="<?= h(url('/configuracoes/listas/salvar')) ?>" class="row g-2 align-items-end mb-3">
      <?= Csrf::campo() ?>
      <input type="hidden" name="tipo" value="<?= h($tipo) ?>">
      <div class="col-12 <?= in_array($tipo, ['linha', 'tipo_produto'], true) ? 'col-md-6' : 'col-md-9' ?>">
        <label class="form-label" for="novoValor">Novo item</label>
        <input class="form-control" id="novoValor" name="valor" maxlength="120" required>
      </div>
      <?php if (in_array($tipo, ['linha', 'tipo_produto'], true)): ?>
      <div class="col-6 col-md-3">
        <label class="form-label" for="novaMargem">Margem (%)</label>
        <input class="form-control" id="novaMargem" name="margem_percentual" inputmode="decimal" maxlength="6" placeholder="opcional">
      </div>
      <?php endif; ?>
      <div class="col-6 col-md-3">
        <button class="btn btn-primary w-100" type="submit">Adicionar</button>
      </div>
    </form>

    <ul class="list-group lista-ordenavel" id="listaItens" data-ordenar-url="<?= h(url('/configuracoes/listas/ordenar')) ?>" data-ordenar-chave="tipo" data-ordenar-valor="<?= h($tipo) ?>">
      <?php foreach ($itens as $i): ?>
      <li class="list-group-item<?= (int) $i['ativo'] ? '' : ' item-inativo' ?>" data-id="<?= (int) $i['id'] ?>">
        <form method="post" action="<?= h(url('/configuracoes/listas/salvar')) ?>" class="d-flex flex-wrap align-items-center gap-2">
          <?= Csrf::campo() ?>
          <input type="hidden" name="tipo" value="<?= h($tipo) ?>">
          <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
<span class="d-inline-flex">
      <button type="button" class="btn btn-mover" data-mover="-1" aria-label="Subir <?= h($i['valor']) ?>"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
      <button type="button" class="btn btn-mover" data-mover="1" aria-label="Descer <?= h($i['valor']) ?>"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
    </span>
          <span class="alca" aria-hidden="true" title="Arrastar"><i class="bi bi-grip-vertical"></i></span>
          <label class="visually-hidden" for="valor<?= (int) $i['id'] ?>">Nome do item</label>
          <input class="form-control flex-grow-1 campo-lista" id="valor<?= (int) $i['id'] ?>" name="valor" maxlength="120" required value="<?= h($i['valor']) ?>">
          <?php if (in_array($tipo, ['linha', 'tipo_produto'], true)): ?>
          <label class="visually-hidden" for="margem<?= (int) $i['id'] ?>">Margem (%)</label>
          <input class="form-control campo-margem" id="margem<?= (int) $i['id'] ?>" name="margem_percentual" inputmode="decimal" maxlength="6" placeholder="Margem %" value="<?= $i['margem_percentual'] === null ? '' : h(str_replace('.', ',', rtrim(rtrim((string) $i['margem_percentual'], '0'), '.'))) ?>">
          <?php endif; ?>
          <div class="form-check form-switch m-0">
            <input class="form-check-input" type="checkbox" role="switch" id="ativo<?= (int) $i['id'] ?>" name="ativo" value="1"<?= (int) $i['ativo'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="ativo<?= (int) $i['id'] ?>">Ativo</label>
          </div>
          <button class="btn btn-outline-primary" type="submit">Salvar</button>
        </form>
      </li>
      <?php endforeach; ?>
    </ul>
    <div id="statusOrdem" class="aviso-ordem" role="status" aria-live="polite"></div>
  </div>
</div>

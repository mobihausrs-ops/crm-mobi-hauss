<?php
$funilAtual = null;
foreach ($funis as $f) {
    if ((int) $f['id'] === $funilId) {
        $funilAtual = $f;
    }
}
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="fw-semibold me-1">Funil:</span>
  <?php foreach ($funis as $f): ?>
  <a class="btn <?= (int) $f['id'] === $funilId ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= h(url('/configuracoes?aba=funis&funil=' . (int) $f['id'])) ?>">
    <?= h($f['nome']) ?><?= (int) $f['ativo'] ? '' : ' (inativo)' ?>
  </a>
  <?php endforeach; ?>
  <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#novoFunil" aria-expanded="false" aria-controls="novoFunil">
    <i class="bi bi-plus-lg" aria-hidden="true"></i> Novo funil
  </button>
</div>

<div class="collapse mb-3" id="novoFunil">
  <div class="card card-body">
    <form method="post" action="<?= h(url('/configuracoes/funis/salvar')) ?>" class="row g-2 align-items-end">
      <?= Csrf::campo() ?>
      <input type="hidden" name="ativo" value="1">
      <div class="col-12 col-md-5">
        <label class="form-label" for="novoFunilNome">Nome do funil</label>
        <input class="form-control" id="novoFunilNome" name="nome" maxlength="80" required>
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label" for="novoFunilTipo">Tipo de produto padrão</label>
        <select class="form-select" id="novoFunilTipo" name="tipo_produto_id">
          <option value="">Nenhum</option>
          <?php foreach ($tiposProduto as $t): ?>
          <option value="<?= (int) $t['id'] ?>"><?= h($t['valor']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <button class="btn btn-primary w-100" type="submit">Criar funil</button>
      </div>
    </form>
  </div>
</div>

<?php if ($funilAtual): ?>
<div class="card mb-3">
  <div class="card-body">
    <h2 class="h6">Dados do funil</h2>
    <form method="post" action="<?= h(url('/configuracoes/funis/salvar')) ?>" class="row g-2 align-items-end">
      <?= Csrf::campo() ?>
      <input type="hidden" name="id" value="<?= (int) $funilAtual['id'] ?>">
      <div class="col-12 col-md-4">
        <label class="form-label" for="funilNome">Nome</label>
        <input class="form-control" id="funilNome" name="nome" maxlength="80" required value="<?= h($funilAtual['nome']) ?>">
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label" for="funilTipo">Tipo de produto padrão</label>
        <select class="form-select" id="funilTipo" name="tipo_produto_id">
          <option value="">Nenhum</option>
          <?php foreach ($tiposProduto as $t): ?>
          <option value="<?= (int) $t['id'] ?>"<?= (int) $funilAtual['tipo_produto_id'] === (int) $t['id'] ? ' selected' : '' ?>><?= h($t['valor']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <div class="form-check form-switch mb-2">
          <input class="form-check-input" type="checkbox" role="switch" id="funilAtivo" name="ativo" value="1"<?= (int) $funilAtual['ativo'] ? ' checked' : '' ?>>
          <label class="form-check-label" for="funilAtivo">Ativo</label>
        </div>
      </div>
      <div class="col-6 col-md-2">
        <button class="btn btn-primary w-100" type="submit">Salvar</button>
      </div>
    </form>
  </div>
</div>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
  <h2 class="h6 mb-0">Etapas de "<?= h($funilAtual['nome']) ?>"</h2>
  <button class="btn btn-outline-secondary" type="button" data-bs-toggle="modal" data-bs-target="#modalEtapa" data-etapa-nova>
    <i class="bi bi-plus-lg" aria-hidden="true"></i> Nova etapa
  </button>
</div>
<p class="small text-body-secondary">Arraste pela alça <i class="bi bi-grip-vertical" aria-hidden="true"></i> ou use as setas para mudar a ordem (salva sozinho). As regras do sistema usam o <strong>tipo</strong> e os <strong>marcadores</strong> da etapa, nunca o nome: pode renomear à vontade.</p>

<ul class="list-group mb-2 lista-ordenavel" id="listaEtapas" data-ordenar-url="<?= h(url('/configuracoes/etapas/ordenar')) ?>" data-ordenar-chave="funil_id" data-ordenar-valor="<?= (int) $funilAtual['id'] ?>">
  <?php foreach ($etapas as $e): ?>
  <li class="list-group-item d-flex align-items-center gap-2 flex-wrap<?= (int) $e['ativa'] ? '' : ' item-inativo' ?>" data-id="<?= (int) $e['id'] ?>">
<span class="d-inline-flex">
      <button type="button" class="btn btn-mover" data-mover="-1" aria-label="Subir <?= h($e['nome']) ?>"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
      <button type="button" class="btn btn-mover" data-mover="1" aria-label="Descer <?= h($e['nome']) ?>"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
    </span>
    <span class="alca" aria-hidden="true" title="Arrastar"><i class="bi bi-grip-vertical"></i></span>
    <span class="bolinha" data-cor="<?= h($e['cor']) ?>" aria-hidden="true"></span>
    <span class="flex-grow-1">
      <span class="fw-semibold"><?= h($e['nome']) ?></span>
      <span class="badge text-bg-light border ms-1"><?= h(EtapaRepository::TIPOS[$e['tipo']] ?? $e['tipo']) ?></span>
      <?php if ((int) $e['marca_qualificado']): ?><span class="badge text-bg-info ms-1">Marca qualificado</span><?php endif; ?>
      <?php if ((int) $e['exige_valor_orcamento']): ?><span class="badge text-bg-warning ms-1">Exige valor do orçamento</span><?php endif; ?>
      <?php if ((int) $e['exige_motivo']): ?><span class="badge text-bg-secondary ms-1">Exige motivo</span><?php endif; ?>
      <?php if (!(int) $e['ativa']): ?><span class="badge text-bg-dark ms-1">Inativa</span><?php endif; ?>
      <span class="small text-body-secondary ms-1"><?= (int) $e['probabilidade'] ?>%</span>
    </span>
    <button class="btn btn-outline-primary btn-sm-alvo btn-editar" type="button" data-bs-toggle="modal" data-bs-target="#modalEtapa"
      data-etapa='<?= h(json_encode(array_map('strval', $e), JSON_UNESCAPED_UNICODE)) ?>'>
      Editar
    </button>
  </li>
  <?php endforeach; ?>
</ul>
<div id="statusOrdem" class="aviso-ordem" role="status" aria-live="polite"></div>

<div class="modal fade" id="modalEtapa" tabindex="-1" aria-labelledby="modalEtapaTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <form class="modal-content" method="post" action="<?= h(url('/configuracoes/etapas/salvar')) ?>">
      <?= Csrf::campo() ?>
      <input type="hidden" name="funil_id" value="<?= (int) $funilAtual['id'] ?>">
      <input type="hidden" name="id" id="etapaId" value="">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modalEtapaTitulo">Etapa</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label" for="etapaNome">Nome</label>
          <input class="form-control" id="etapaNome" name="nome" maxlength="80" required>
        </div>
        <div class="mb-3">
          <label class="form-label" for="etapaTipo">Tipo</label>
          <select class="form-select" id="etapaTipo" name="tipo" aria-describedby="etapaTipoAjuda">
            <?php foreach (EtapaRepository::TIPOS as $valor => $rotulo): ?>
            <option value="<?= h($valor) ?>"><?= h($rotulo) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text" id="etapaTipoAjuda">Aberta: em andamento. Ganho: venda fechada. Perdido e Não qualificado pedem motivo. Cancelado: só para vendas desfeitas.</div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label" for="etapaCor">Cor</label>
            <input type="color" class="form-control form-control-color w-100" id="etapaCor" name="cor" value="#6c757d">
          </div>
          <div class="col-6">
            <label class="form-label" for="etapaProb">Probabilidade (%)</label>
            <input type="number" class="form-control" id="etapaProb" name="probabilidade" min="0" max="100" step="1" value="0" inputmode="numeric" required>
          </div>
          <div class="col-12">
            <label class="form-label" for="etapaDias">Alerta de parada (dias)</label>
            <input type="number" class="form-control" id="etapaDias" name="dias_parada" min="1" max="365" step="1" inputmode="numeric" placeholder="Padrão das automações" aria-describedby="etapaDiasAjuda">
            <div class="form-text" id="etapaDiasAjuda">Avisa quando uma oportunidade fica nesta etapa por mais dias que isso. Vazio usa o padrão de Configurações &gt; Automações.</div>
          </div>
        </div>
        <fieldset>
          <legend class="form-label fs-6">Marcadores</legend>
          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" id="etapaQual" name="marca_qualificado" value="1">
            <label class="form-check-label" for="etapaQual">Marca o lead como qualificado</label>
          </div>
          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" id="etapaOrc" name="exige_valor_orcamento" value="1">
            <label class="form-check-label" for="etapaOrc">Exige valor do orçamento</label>
          </div>
          <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" id="etapaMot" name="exige_motivo" value="1">
            <label class="form-check-label" for="etapaMot">Exige motivo</label>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="etapaAtiva" name="ativa" value="1" checked>
            <label class="form-check-label" for="etapaAtiva">Etapa ativa</label>
          </div>
        </fieldset>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar etapa</button>
      </div>
    </form>
  </div>
</div>
<?php else: ?>
<div class="alert alert-info">Nenhum funil cadastrado. Crie o primeiro em "Novo funil".</div>
<?php endif; ?>

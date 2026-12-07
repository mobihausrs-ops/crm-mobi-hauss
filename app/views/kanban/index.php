<?php
$filtrosAtivos = array_filter($f, static fn($v) => $v !== '');
$baseFiltro = static fn(array $extra = []) => url('/kanban') . '?' . http_build_query(array_filter($extra + $f + ['funil' => $funilId], static fn($v) => $v !== ''));
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <div class="btn-group" role="group" aria-label="Funil">
    <?php foreach ($funis as $fu): ?>
    <a class="btn <?= (int) $fu['id'] === $funilId ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= h($baseFiltro(['funil' => (int) $fu['id']])) ?>"<?= (int) $fu['id'] === $funilId ? ' aria-current="page"' : '' ?>><?= h($fu['nome']) ?></a>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#filtrosKanban" aria-expanded="<?= $filtrosAtivos ? 'true' : 'false' ?>" aria-controls="filtrosKanban">
    <i class="bi bi-funnel" aria-hidden="true"></i> Filtros<?= $filtrosAtivos ? ' (' . count($filtrosAtivos) . ')' : '' ?>
  </button>
  <form method="get" action="<?= h(url('/kanban')) ?>" class="ms-auto d-flex gap-2 busca-kanban" role="search">
    <input type="hidden" name="funil" value="<?= (int) $funilId ?>">
    <?php foreach ($f as $k => $v): if ($k !== 'q' && $v !== ''): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endif; endforeach; ?>
    <label class="visually-hidden" for="buscaKanban">Buscar</label>
    <input class="form-control" id="buscaKanban" name="q" maxlength="100" placeholder="Buscar nome, telefone" value="<?= h($f['q']) ?>">
    <button class="btn btn-outline-primary" type="submit" aria-label="Buscar"><i class="bi bi-search" aria-hidden="true"></i></button>
  </form>
</div>

<form method="get" action="<?= h(url('/kanban')) ?>" class="collapse<?= $filtrosAtivos ? ' show' : '' ?> card card-body mb-3" id="filtrosKanban">
  <input type="hidden" name="funil" value="<?= (int) $funilId ?>">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="fLinha">Linha</label>
      <select class="form-select" id="fLinha" name="linha"><?php View::partial('opcoes', ['itens' => $listas['linha'], 'sel' => $f['linha'], 'vazio' => 'Todas']); ?></select>
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="fOrigem">Origem</label>
      <select class="form-select" id="fOrigem" name="origem"><?php View::partial('opcoes', ['itens' => $listas['origem'], 'sel' => $f['origem'], 'vazio' => 'Todas']); ?></select>
    </div>
    <div class="col-12 col-md-3 col-xl-2">
      <label class="form-label" for="fCampanha">Campanha</label>
      <select class="form-select" id="fCampanha" name="campanha">
        <option value="">Todas</option>
        <?php foreach ($campanhas as $cp): ?><option value="<?= h($cp['id']) ?>"<?= $f['campanha'] === (string) $cp['id'] ? ' selected' : '' ?>><?= h($cp['nome']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php /* Filtro por vendedor: preparado, oculto enquanto houver só o perfil gestor (v1) */ ?>
    <input type="hidden" name="vendedor" value="<?= h($f['vendedor']) ?>">
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="fDe">Criado de</label>
      <input type="date" class="form-control" id="fDe" name="de" value="<?= h($f['de']) ?>">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
      <label class="form-label" for="fAte">até</label>
      <input type="date" class="form-control" id="fAte" name="ate" value="<?= h($f['ate']) ?>">
    </div>
    <div class="col-12 col-md-3 col-xl-2">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" id="fTestes" name="so_testes" value="1"<?= $f['so_testes'] === '1' ? ' checked' : '' ?>>
        <label class="form-check-label" for="fTestes">Só leads de teste</label>
      </div>
    </div>
    <input type="hidden" name="q" value="<?= h($f['q']) ?>">
    <div class="col-12 d-flex gap-2">
      <button class="btn btn-primary" type="submit">Aplicar filtros</button>
      <a class="btn btn-outline-secondary" href="<?= h(url('/kanban?funil=' . (int) $funilId)) ?>">Limpar</a>
    </div>
  </div>
</form>

<?php if (!$etapas): ?>
<div class="alert alert-info">Este funil não tem etapas ativas. Configure em Configurações &gt; Funis e etapas.</div>
<?php else: ?>
<p class="small text-body-secondary d-lg-none mb-2">Arraste o cartão pela alça ou use "Mover" no cartão. Deslize para o lado para ver as outras etapas.</p>
<div class="kanban" id="kanban" data-funil="<?= (int) $funilId ?>" data-agora="<?= h($agora) ?>"
     data-atualizar-url="<?= h(url('/kanban/atualizacoes') . '?' . http_build_query(array_filter($f + ['funil' => $funilId], static fn($v) => $v !== ''))) ?>"
     data-ficha-url="<?= h(url('/oportunidades/')) ?>">
  <?php foreach ($etapas as $e):
      $eid = (int) $e['id'];
      $t = $totais[$eid] ?? ['qtd' => 0, 'soma' => 0];
      $lista = $cartoes[$eid] ?? [];
  ?>
  <section class="kanban-coluna" aria-labelledby="col<?= $eid ?>" data-soma-inicial="<?= h(number_format((float) $t['soma'], 2, '.', '')) ?>">
    <header class="kanban-cabeca" data-cor="<?= h($e['cor']) ?>">
      <h2 class="h6 mb-0" id="col<?= $eid ?>"><?= h($e['nome']) ?></h2>
      <div class="small text-body-secondary"><span data-qtd><?= (int) $t['qtd'] ?></span> · <span data-soma><?= h(moeda($t['soma'])) ?></span></div>
    </header>
    <ol class="kanban-lista list-unstyled" data-etapa='<?= h(json_encode(['id' => $eid, 'nome' => $e['nome'], 'tipo' => $e['tipo'], 'orc' => (int) $e['exige_valor_orcamento'], 'mot' => (int) $e['exige_motivo']], JSON_UNESCAPED_UNICODE)) ?>' aria-label="Cartões em <?= h($e['nome']) ?>">
      <?php foreach ($lista as $c): echo View::capturar('kanban/cartao', ['c' => KanbanController::cartaoJson($c), 'etapas' => $etapas]); endforeach; ?>
    </ol>
    <?php if ($t['qtd'] > count($lista)): ?>
    <p class="small text-body-secondary px-2">Mostrando <?= count($lista) ?> de <?= (int) $t['qtd'] ?>. Use os filtros ou a lista de Leads para ver os demais.</p>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
</div>
<template id="modeloCartao"><?= View::capturar('kanban/cartao', ['c' => null, 'etapas' => $etapas]) ?></template>
<?php endif; ?>

<?php View::partial('modal_mover', ['motivos' => ['motivo_perda' => $listas['motivo_perda'], 'motivo_nao_qualificado' => $listas['motivo_nao_qualificado'], 'motivo_cancelamento' => $listas['motivo_cancelamento']]]); ?>

<div class="offcanvas offcanvas-end painel-ficha" tabindex="-1" id="painelFicha" aria-labelledby="painelFichaTitulo">
  <div class="offcanvas-header border-bottom">
    <h2 class="offcanvas-title h5" id="painelFichaTitulo">Oportunidade</h2>
    <a class="btn btn-icone ms-auto" href="#" id="fichaPaginaInteira" title="Abrir em página inteira" aria-label="Abrir em página inteira"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
  </div>
  <div class="offcanvas-body" id="painelFichaCorpo"></div>
</div>

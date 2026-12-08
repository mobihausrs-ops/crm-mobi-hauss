<?php
// Cartão do Kanban. Com $c = null gera o modelo vazio usado pelo JavaScript (polling).
$v = $c ?? ['id' => 0, 'nome' => '', 'linha' => '', 'cidade' => '', 'origem' => '', 'anuncio' => false, 'valor_txt' => '', 'dias_etapa' => 0, 'sem_resposta' => null, 'teste' => false, 'presencial' => false, 'valor' => null, 'valor_orcamento' => null, 'tarefas' => 0, 'tarefa_atrasada' => false];
?>
<li class="kanban-cartao" data-id="<?= (int) $v['id'] ?>" data-valor="<?= h((string) ($v['valor'] ?? '')) ?>" data-orcamento="<?= h((string) ($v['valor_orcamento'] ?? '')) ?>">
  <div class="d-flex align-items-start gap-1">
    <span class="alca" aria-hidden="true" title="Arrastar"><i class="bi bi-grip-vertical"></i></span>
    <a href="<?= h(url('/oportunidades/' . (int) $v['id'])) ?>" class="kanban-abrir flex-grow-1 text-reset text-decoration-none" data-abrir-ficha>
      <span class="fw-semibold d-block" data-c="nome"><?= h($v['nome']) ?></span>
      <span class="small text-body-secondary d-block"><span data-c="linha"><?= h($v['linha']) ?></span><span data-c="cidade-sep"><?= $v['cidade'] !== '' ? ' · ' : '' ?></span><span data-c="cidade"><?= h($v['cidade']) ?></span></span>
    </a>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-1 mt-1 small">
    <span class="badge text-bg-light border" data-c="origem" title="Origem"><?= h($v['origem']) ?></span>
    <span class="badge text-bg-primary<?= $v['anuncio'] ? '' : ' d-none' ?>" data-c="anuncio">Anúncio</span>
    <span class="badge text-bg-warning<?= $v['teste'] ? '' : ' d-none' ?>" data-c="teste">Teste</span>
    <span class="badge text-bg-success<?= $v['presencial'] ? '' : ' d-none' ?>" data-c="presencial">Presencial</span>
    <span class="badge <?= $v['tarefa_atrasada'] ? 'text-bg-danger' : 'text-bg-info' ?><?= $v['tarefas'] ? '' : ' d-none' ?>" data-c="tarefas" title="Tarefas pendentes (abra o cartão para concluir)"><?= (int) $v['tarefas'] ?> <?= (int) $v['tarefas'] === 1 ? 'tarefa' : 'tarefas' ?><?= $v['tarefa_atrasada'] ? ' (atrasada)' : '' ?></span>
    <span class="badge text-bg-danger<?= $v['sem_resposta'] ? '' : ' d-none' ?>" data-c="sem_resposta">Sem resposta há <?= h((string) $v['sem_resposta']) ?></span>
  </div>
  <div class="d-flex align-items-center gap-2 mt-1 small">
    <span class="fw-semibold" data-c="valor_txt"><?= h($v['valor_txt']) ?></span>
    <button type="button" class="btn btn-icone btn-tarefa-cartao" data-nova-tarefa data-oportunidade="<?= (int) $v['id'] ?>" data-nome="<?= h($v['nome']) ?>" aria-label="Nova tarefa para <?= h($v['nome']) ?>" title="Nova tarefa"><i class="bi bi-calendar-plus" aria-hidden="true"></i></button>
    <button type="button" class="btn btn-icone btn-tarefa-cartao" data-novo-compromisso data-oportunidade="<?= (int) $v['id'] ?>" data-nome="<?= h($v['nome']) ?>" aria-label="Novo compromisso com <?= h($v['nome']) ?>" title="Novo compromisso na agenda"><i class="bi bi-calendar-event" aria-hidden="true"></i></button>
    <span class="text-body-secondary ms-auto" data-c="dias"><?= (int) $v['dias_etapa'] === 0 ? 'hoje na etapa' : 'há ' . (int) $v['dias_etapa'] . ((int) $v['dias_etapa'] === 1 ? ' dia' : ' dias') . ' na etapa' ?></span>
  </div>
  <div class="mt-1 input-group">
    <label class="visually-hidden" for="mover<?= (int) $v['id'] ?>">Mover <?= h($v['nome']) ?> para</label>
    <select class="form-select form-select-sm seletor-mover" id="mover<?= (int) $v['id'] ?>" data-mover-cartao>
      <option value="">Mover para…</option>
      <?php foreach ($etapas as $e): ?><option value="<?= (int) $e['id'] ?>"><?= h($e['nome']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-outline-secondary btn-mover-ir" type="button" data-mover-ir aria-label="Mover <?= h($v['nome']) ?>">Mover</button>
  </div>
</li>

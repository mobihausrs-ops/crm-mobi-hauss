<?php
// Etapa 9: funil de pós-venda (Contrato → Em produção → Pronto → Entregue → Montado → Concluído) e assistências em aberto.
// $colunas (status => pedidos), $q, $alertas, $assistencias
?>
<?php if ($alertas['atrasado'] || $alertas['prazo_proximo']): ?>
<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="status">
  <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
  <span class="flex-grow-1">
    <?php if ($alertas['atrasado']): ?><strong><?= h(PainelFormato::plural($alertas['atrasado'], 'pedido atrasado', 'pedidos atrasados')) ?></strong> (prazo prometido passou sem entrega)<?= $alertas['prazo_proximo'] ? '; ' : '.' ?><?php endif; ?>
    <?php if ($alertas['prazo_proximo']): ?><strong><?= h(PainelFormato::plural($alertas['prazo_proximo'], 'pedido', 'pedidos')) ?></strong> com prazo em até <?= PedidoRepository::DIAS_ALERTA_PRAZO ?> dias e ainda sem "Pronto".<?php endif; ?>
  </span>
</div>
<?php endif; ?>

<form method="get" action="<?= h(url('/pedidos')) ?>" class="d-flex flex-wrap gap-2 mb-3" role="search" aria-label="Buscar pedido">
  <label class="visually-hidden" for="pedBusca">Buscar por cliente ou número do pedido</label>
  <input class="form-control flex-grow-1 campo-busca-pedido" id="pedBusca" name="q" maxlength="100" value="<?= h($q) ?>" placeholder="Buscar por cliente ou número do pedido">
  <button class="btn btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Buscar</button>
  <?php if ($q !== ''): ?><a class="btn btn-outline-secondary" href="<?= h(url('/pedidos')) ?>">Limpar</a><?php endif; ?>
</form>

<?php $totalPedidos = array_sum(array_map('count', $colunas)); ?>
<?php if ($totalPedidos === 0): ?>
<div class="alert alert-light border" role="status">
  <?= $q !== '' ? 'Nenhum pedido encontrado para esta busca.' : 'Nenhum pedido ainda. O pedido nasce sozinho quando uma oportunidade é movida para a etapa de venda fechada.' ?>
</div>
<?php else: ?>
<p class="small text-body-secondary d-lg-none mb-2">Arraste o cartão pela alça ou use "Mover para…" no cartão. Deslize para o lado para ver os outros status.</p>
<div class="kanban kanban-pedidos" id="kanbanPedidos" data-status-url="<?= h(url('/pedidos/')) ?>">
  <?php foreach (PedidoRepository::STATUS as $st => $rotulo): $lista = $colunas[$st]; ?>
  <section class="kanban-coluna" aria-labelledby="colp<?= h($st) ?>">
    <header class="kanban-cabeca">
      <h2 class="h6 mb-0" id="colp<?= h($st) ?>"><?= h($rotulo) ?></h2>
      <div class="small text-body-secondary"><span data-qtd><?= count($lista) ?></span></div>
    </header>
    <ol class="kanban-lista list-unstyled" data-status="<?= h($st) ?>" aria-label="Pedidos em <?= h($rotulo) ?>">
      <?php foreach ($lista as $p): $nome = $p['numero'] ? 'Pedido nº ' . $p['numero'] : 'Pedido #' . (int) $p['id']; ?>
      <li class="kanban-cartao" data-id="<?= (int) $p['id'] ?>">
        <div class="d-flex align-items-start gap-1">
          <span class="alca" aria-hidden="true" title="Arrastar"><i class="bi bi-grip-vertical"></i></span>
          <a href="<?= h(url('/pedidos/' . (int) $p['id'])) ?>" class="kanban-abrir flex-grow-1 text-reset text-decoration-none">
            <span class="fw-semibold d-block"><?= h($p['contato_nome']) ?></span>
            <span class="small text-body-secondary d-block"><?= h($nome) ?><?= $p['montador'] ? ' · ' . h($p['montador']) : '' ?></span>
          </a>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 mt-1 small">
          <?php if ($p['situacao'] === 'atrasado'): ?><span class="badge text-bg-danger">Atrasado</span><?php elseif ($p['situacao'] === 'prazo_proximo'): ?><span class="badge text-bg-warning">Prazo próximo</span><?php endif; ?>
          <?php if ((int) $p['assistencias_abertas']): ?><span class="badge text-bg-info"><?= h(PainelFormato::plural((int) $p['assistencias_abertas'], 'assistência', 'assistências')) ?></span><?php endif; ?>
          <span class="text-body-secondary"><?= $p['prazo_entrega'] ? 'Prazo ' . h(date('d/m/Y', strtotime($p['prazo_entrega']))) : 'Sem prazo prometido' ?></span>
          <?php if (Acesso::ehGestor() && $p['vendedor_nome']): ?><span class="text-body-secondary">· <?= h($p['vendedor_nome']) ?></span><?php endif; ?>
        </div>
        <form method="post" action="<?= h(url('/pedidos/' . (int) $p['id'] . '/status')) ?>" class="mt-1 input-group">
          <?= Csrf::campo() ?>
          <label class="visually-hidden" for="pmover<?= (int) $p['id'] ?>">Mover pedido de <?= h($p['contato_nome']) ?> para</label>
          <select class="form-select form-select-sm seletor-mover" id="pmover<?= (int) $p['id'] ?>" name="status" required>
            <option value="">Mover para…</option>
            <?php foreach (PedidoRepository::STATUS as $k => $r): if ($k === $st) { continue; } ?><option value="<?= h($k) ?>"><?= h($r) ?></option><?php endforeach; ?>
          </select>
          <button class="btn btn-outline-secondary btn-mover-ir" type="submit" aria-label="Mover pedido de <?= h($p['contato_nome']) ?>">Mover</button>
        </form>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<section class="mt-4" aria-labelledby="tituloAssist">
  <h2 class="h5" id="tituloAssist">Assistências em aberto</h2>
  <?php if (!$assistencias): ?>
  <p class="text-body-secondary">Nenhuma assistência em aberto. Para abrir, entre no pedido e use "Abrir assistência".</p>
  <?php else: ?>
  <ul class="list-group">
    <?php foreach ($assistencias as $a): ?>
    <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
      <div class="flex-grow-1 text-break">
        <div><span class="badge text-bg-light border"><?= h(PedidoRepository::TIPOS_ASSISTENCIA[$a['tipo']] ?? $a['tipo']) ?></span>
          <span class="badge <?= $a['status'] === 'agendada' ? 'text-bg-primary' : 'text-bg-warning' ?>"><?= h(PedidoRepository::STATUS_ASSISTENCIA[$a['status']] ?? $a['status']) ?></span>
          <strong><?= h($a['contato_nome']) ?></strong></div>
        <div class="small text-body-secondary">Aberta em <?= h(data_br($a['aberta_em'], 'd/m/Y')) ?><?= $a['compromisso_inicio'] ? ' · agendada para ' . h(data_br($a['compromisso_inicio'])) : '' ?></div>
        <div class="small texto-anotacao"><?= h(mb_strimwidth((string) $a['descricao'], 0, 160, '…')) ?></div>
      </div>
      <a class="btn btn-outline-primary" href="<?= h(url('/pedidos/' . (int) $a['pedido_id'] . '#assistencias')) ?>">Abrir pedido</a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

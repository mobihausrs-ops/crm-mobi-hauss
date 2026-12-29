<?php
// Etapa 9: ficha do pedido. $p, $assistencias, $compromissos, $linkGoogle
$id = (int) $p['id'];
$base = url('/pedidos/' . $id);
$cancelado = $p['cancelado_em'] !== null;
$montado = in_array($p['status'], ['montado', 'concluido'], true);
$voltar = '/pedidos/' . $id;
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3" data-recarregar-compromisso>
  <div class="flex-grow-1">
    <div class="h5 mb-0"><?= h($p['contato_nome']) ?> · <?= $p['numero'] ? 'Pedido nº ' . h($p['numero']) : 'Pedido #' . $id ?></div>
    <div class="small text-body-secondary">Venda em <?= h($p['data_venda'] ? date('d/m/Y', strtotime($p['data_venda'])) : '—') ?><?= $p['vendedor_nome'] ? ' · ' . h($p['vendedor_nome']) : '' ?></div>
  </div>
  <a class="btn btn-outline-primary" href="<?= h(url('/oportunidades/' . (int) $p['oportunidade_id'])) ?>"><i class="bi bi-person-lines-fill" aria-hidden="true"></i> Ficha do cliente</a>
  <a class="btn btn-outline-secondary" href="<?= h(url('/pedidos')) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Pedidos</a>
</div>

<?php if ($cancelado): ?>
<div class="alert alert-secondary">Pedido cancelado em <?= h(data_br($p['cancelado_em'], 'd/m/Y')) ?>, junto com a venda. Os compromissos futuros ligados a ele foram cancelados junto. Se a oportunidade voltar para venda fechada, o pedido volta sozinho, mas os compromissos cancelados precisam ser agendados de novo.</div>
<?php elseif ($p['situacao'] === 'atrasado'): ?>
<div class="alert alert-danger" role="status"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Atrasado: o prazo prometido era <?= h(date('d/m/Y', strtotime($p['prazo_entrega']))) ?> e o pedido ainda não foi entregue.</div>
<?php elseif ($p['situacao'] === 'prazo_proximo'): ?>
<div class="alert alert-warning" role="status"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Prazo de entrega em <?= h(date('d/m/Y', strtotime($p['prazo_entrega']))) ?> e o pedido ainda não está Pronto.</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-xl-6">
    <section class="card mb-3" aria-labelledby="tStatus">
      <div class="card-body">
        <h2 class="h6" id="tStatus">Status</h2>
        <ol class="etapas-pedido list-unstyled d-flex flex-wrap gap-1 mb-3" aria-label="Andamento do pedido">
          <?php $passou = true; foreach (PedidoRepository::STATUS as $k => $r): $atual = $k === $p['status']; ?>
          <li class="badge <?= $atual ? 'text-bg-primary' : ($passou ? 'text-bg-light border' : 'text-bg-light border text-body-secondary') ?>"<?= $atual ? ' aria-current="step"' : '' ?>><?= $passou && !$atual ? '<i class="bi bi-check" aria-hidden="true"></i>' : '' ?><?= h($r) ?></li>
          <?php if ($atual) { $passou = false; } endforeach; ?>
        </ol>
        <?php if (!$cancelado): ?>
        <form method="post" action="<?= h($base . '/status') ?>" class="d-flex flex-wrap gap-2 align-items-end">
          <?= Csrf::campo() ?>
          <input type="hidden" name="voltar" value="ficha">
          <div class="flex-grow-1">
            <label class="form-label" for="pedStatus">Mudar para</label>
            <select class="form-select" id="pedStatus" name="status" required>
              <?php foreach (PedidoRepository::STATUS as $k => $r): ?><option value="<?= h($k) ?>"<?= $k === $p['status'] ? ' selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-primary" type="submit">Mudar status</button>
        </form>
        <p class="small text-body-secondary mt-2 mb-0">Entregue e Montado sem data usam a data de hoje; corrija abaixo se precisar. Ao marcar Montado, o CRM cria as tarefas de pedir NPS, avaliação no Google e foto, e a recompra passa a contar da montagem.</p>
        <?php endif; ?>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tDadosPed">
      <form method="post" action="<?= h($base . '/salvar') ?>" class="card-body">
        <?= Csrf::campo() ?>
        <h2 class="h6" id="tDadosPed">Dados do pedido</h2>
        <div class="row g-2">
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedNumero">Número do pedido</label>
            <input class="form-control" id="pedNumero" name="numero" maxlength="30" value="<?= h($p['numero']) ?>"<?= $cancelado ? ' disabled' : '' ?>>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedContrato">Data do contrato</label>
            <input type="date" class="form-control" id="pedContrato" name="data_contrato" value="<?= h($p['data_contrato']) ?>"<?= $cancelado ? ' disabled' : '' ?>>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedPrazo">Prazo de entrega prometido</label>
            <input type="date" class="form-control" id="pedPrazo" name="prazo_entrega" value="<?= h($p['prazo_entrega']) ?>"<?= $cancelado ? ' disabled' : '' ?>>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedEntrega">Data de entrega</label>
            <input type="date" class="form-control" id="pedEntrega" name="data_entrega" value="<?= h($p['data_entrega']) ?>"<?= $cancelado ? ' disabled' : '' ?>>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedMontagem">Data de montagem</label>
            <input type="date" class="form-control" id="pedMontagem" name="data_montagem" value="<?= h($p['data_montagem']) ?>"<?= $cancelado ? ' disabled' : '' ?>>
          </div>
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedMontador">Montador</label>
            <input class="form-control" id="pedMontador" name="montador" maxlength="120" value="<?= h($p['montador']) ?>"<?= $cancelado ? ' disabled' : '' ?>>
          </div>
          <div class="col-12">
            <label class="form-label" for="pedObs">Observação</label>
            <textarea class="form-control" id="pedObs" name="observacao" rows="2" maxlength="2000"<?= $cancelado ? ' disabled' : '' ?>><?= h($p['observacao']) ?></textarea>
          </div>
        </div>
        <?php if (!$cancelado): ?><button class="btn btn-primary mt-2" type="submit">Salvar dados</button><?php endif; ?>
      </form>
    </section>
  </div>

  <div class="col-12 col-xl-6">
    <section class="card mb-3" aria-labelledby="tPos">
      <form method="post" action="<?= h($base . '/pos-montagem') ?>" class="card-body">
        <?= Csrf::campo() ?>
        <h2 class="h6" id="tPos">Pós-montagem</h2>
        <?php if (!$montado): ?><p class="small text-body-secondary">As tarefas de pós-montagem aparecem quando o pedido for marcado como Montado.</p><?php endif; ?>
        <div class="row g-2 align-items-end">
          <div class="col-12 col-sm-6">
            <label class="form-label" for="pedNps">Nota NPS (0 a 10)</label>
            <select class="form-select" id="pedNps" name="nps">
              <option value="">Sem nota</option>
              <?php for ($i = 0; $i <= 10; $i++): ?><option value="<?= $i ?>"<?= $p['nps'] !== null && (int) $p['nps'] === $i ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?>
            </select>
          </div>
          <div class="col-12 col-sm-6 small text-body-secondary"><?= $p['nps_em'] ? 'Registrada em ' . h(data_br($p['nps_em'], 'd/m/Y')) : '' ?></div>
          <?php foreach ([
              ['avaliacao_google_pedida', 'Avaliação no Google pedida', 'avaliacao_pedida_em'],
              ['avaliacao_google_recebida', 'Avaliação no Google recebida', 'avaliacao_recebida_em'],
              ['foto_ambiente_pedida', 'Foto do ambiente pedida', null],
              ['foto_ambiente_recebida', 'Foto do ambiente recebida', 'foto_recebida_em'],
          ] as [$campo, $rotulo, $quando]): ?>
          <div class="col-12 col-sm-6">
            <div class="form-check linha-check">
              <input class="form-check-input" type="checkbox" id="<?= h($campo) ?>" name="<?= h($campo) ?>" value="1"<?= (int) $p[$campo] ? ' checked' : '' ?>>
              <label class="form-check-label" for="<?= h($campo) ?>"><?= h($rotulo) ?><?= $quando && $p[$quando] ? ' <span class="text-body-secondary small">(' . h(data_br($p[$quando], 'd/m/Y')) . ')</span>' : '' ?></label>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-2 small">
          <?php if ($linkGoogle !== ''): ?>
          <span class="d-block mb-1">Link de avaliação do Google:</span>
          <div class="input-group">
            <input class="form-control" id="linkGoogle" value="<?= h($linkGoogle) ?>" readonly aria-label="Link de avaliação do Google">
            <button class="btn btn-outline-primary" type="button" data-copiar="#linkGoogle">Copiar link</button>
          </div>
          <?php else: ?>
          <span class="text-body-secondary">Link de avaliação do Google ainda não cadastrado<?= Acesso::ehGestor() ? ' (<a href="' . h(url('/configuracoes?aba=posvenda')) . '">Configurações &gt; Pós-venda</a>)' : ' (o gestor cadastra em Configurações)' ?>.</span>
          <?php endif; ?>
        </div>
        <button class="btn btn-primary mt-2" type="submit">Salvar pós-montagem</button>
      </form>
    </section>

    <section class="card mb-3" aria-labelledby="tAgendaPed">
      <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <h2 class="h6 mb-0 flex-grow-1" id="tAgendaPed">Agenda do cliente</h2>
          <?php if (!$cancelado): ?>
          <button class="btn btn-outline-primary" type="button" data-novo-compromisso data-oportunidade="<?= (int) $p['oportunidade_id'] ?>" data-nome="<?= h($p['contato_nome']) ?>" data-pedido="<?= $id ?>" data-tipo="entrega">Agendar entrega</button>
          <button class="btn btn-outline-primary" type="button" data-novo-compromisso data-oportunidade="<?= (int) $p['oportunidade_id'] ?>" data-nome="<?= h($p['contato_nome']) ?>" data-pedido="<?= $id ?>" data-tipo="montagem">Agendar montagem</button>
          <?php endif; ?>
        </div>
        <?php if (!$compromissos): ?>
        <p class="small text-body-secondary mb-0">Nenhum compromisso com este cliente.</p>
        <?php else: ?>
        <ul class="list-unstyled mb-0 lista-compromissos">
          <?php foreach ($compromissos as $c): echo View::capturar('agenda/item', ['c' => $c, 'voltar' => $voltar, 'semCliente' => true, 'comData' => true]); endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<section class="card mb-3" id="assistencias" aria-labelledby="tAssist">
  <div class="card-body">
    <h2 class="h6" id="tAssist">Assistência técnica</h2>
    <?php if (!$assistencias): ?><p class="small text-body-secondary">Nenhuma assistência aberta para este pedido.</p><?php endif; ?>
    <ul class="list-unstyled">
      <?php foreach ($assistencias as $a): $resolvida = $a['status'] === 'resolvida'; ?>
      <li class="border rounded p-2 mb-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="badge text-bg-light border"><?= h(PedidoRepository::TIPOS_ASSISTENCIA[$a['tipo']] ?? $a['tipo']) ?></span>
          <span class="badge <?= $resolvida ? 'text-bg-success' : ($a['status'] === 'agendada' ? 'text-bg-primary' : 'text-bg-warning') ?>"><?= h(PedidoRepository::STATUS_ASSISTENCIA[$a['status']] ?? $a['status']) ?></span>
          <span class="small text-body-secondary">Aberta em <?= h(data_br($a['aberta_em'])) ?><?= $a['aberta_por_nome'] ? ' por ' . h($a['aberta_por_nome']) : '' ?></span>
        </div>
        <div class="texto-anotacao mt-1"><?= nl2br(h($a['descricao'])) ?></div>
        <?php if ($a['compromisso_inicio']): ?><div class="small mt-1"><i class="bi bi-calendar-event" aria-hidden="true"></i> Agendada para <?= h(data_br($a['compromisso_inicio'])) ?></div><?php endif; ?>
        <?php if ($resolvida): ?>
        <div class="small mt-1"><strong>Resolvida em <?= h(data_br($a['resolvida_em'])) ?><?= $a['resolvida_por_nome'] ? ' por ' . h($a['resolvida_por_nome']) : '' ?>:</strong> <?= nl2br(h($a['resolucao'])) ?></div>
        <form method="post" action="<?= h(url('/assistencias/' . (int) $a['id'] . '/reabrir')) ?>" class="mt-2">
          <?= Csrf::campo() ?>
          <button class="btn btn-outline-secondary" type="submit" data-confirmar="Reabrir esta assistência?">Reabrir</button>
        </form>
        <?php else: ?>
        <div class="d-flex flex-wrap gap-2 mt-2">
          <button class="btn btn-outline-primary" type="button" data-novo-compromisso data-oportunidade="<?= (int) $p['oportunidade_id'] ?>" data-nome="<?= h($p['contato_nome']) ?>" data-assistencia="<?= (int) $a['id'] ?>" data-tipo="assistencia"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Agendar</button>
        </div>
        <details class="mt-2">
          <summary class="link-alvo">Resolver</summary>
          <form method="post" action="<?= h(url('/assistencias/' . (int) $a['id'] . '/resolver')) ?>" class="mt-2">
            <?= Csrf::campo() ?>
            <label class="form-label" for="res<?= (int) $a['id'] ?>">O que foi feito</label>
            <textarea class="form-control" id="res<?= (int) $a['id'] ?>" name="resolucao" rows="2" maxlength="2000" required></textarea>
            <button class="btn btn-success mt-2" type="submit">Marcar como resolvida</button>
          </form>
        </details>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$cancelado): ?>
    <details<?= !$assistencias ? ' open' : '' ?>>
      <summary class="link-alvo">Abrir assistência</summary>
      <form method="post" action="<?= h($base . '/assistencias') ?>" class="row g-2 mt-1">
        <?= Csrf::campo() ?>
        <div class="col-12 col-sm-4">
          <label class="form-label" for="asTipo">Tipo</label>
          <select class="form-select" id="asTipo" name="tipo" required>
            <option value="">Escolha</option>
            <?php foreach (PedidoRepository::TIPOS_ASSISTENCIA as $k => $r): ?><option value="<?= h($k) ?>"><?= h($r) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-sm-8">
          <label class="form-label" for="asDesc">O que precisa ser feito</label>
          <textarea class="form-control" id="asDesc" name="descricao" rows="2" maxlength="2000" required></textarea>
        </div>
        <div class="col-12"><button class="btn btn-primary" type="submit">Abrir assistência</button></div>
      </form>
    </details>
    <?php endif; ?>
  </div>
</section>
<?php if (Acesso::podeVerFinanceiroPedidos()): /* perfil comercial não vê o financeiro do pedido */ ?><?= View::capturar('pedidos/_financeiro', ['p' => $p, 'fin' => FinanceiroController::bloco($p)]) /* Lote 3 (3.1) */ ?><?php endif; ?>
<?= View::capturar('pedidos/_lote4', ['p' => $p, 'assistencias' => $assistencias]) /* Lote 4: medições, montagens, custo das assistências */ ?>

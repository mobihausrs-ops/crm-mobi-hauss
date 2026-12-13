<?php
// Etapa 9: um compromisso (agenda, ficha da oportunidade e ficha do pedido). Espera $c; $voltar (caminho interno);
// $semCliente = true esconde o nome do cliente (dentro da própria ficha); $ajax = true envia os botões por fetch (ficha).
$agendado = $c['status'] === 'agendado';
$comecou = $c['inicio'] <= agora_utc();
$mesmoDia = data_br($c['inicio'], 'Y-m-d') === data_br($c['fim'] ?? $c['inicio'], 'Y-m-d');
$horario = data_br($c['inicio'], 'H:i') . ($c['fim'] ? '–' . data_br($c['fim'], $mesmoDia ? 'H:i' : 'd/m H:i') : '');
$tipoRot = CompromissoRepository::TIPOS[$c['tipo']] ?? $c['tipo'];
$edicao = [
    'id' => (int) $c['id'], 'tipo' => $c['tipo'], 'inicio' => data_br($c['inicio'], 'Y-m-d\TH:i'), 'fim' => $c['fim'] ? data_br($c['fim'], 'Y-m-d\TH:i') : '',
    'responsavel' => $c['responsavel'] !== null ? (int) $c['responsavel'] : '', 'endereco' => (string) $c['endereco'], 'observacao' => (string) $c['observacao'],
    'status' => $c['status'], 'assistencia_id' => $c['assistencia_id'] !== null ? (int) $c['assistencia_id'] : null, 'oportunidade_id' => $c['oportunidade_id'] !== null ? (int) $c['oportunidade_id'] : null, 'nome' => (string) ($c['contato_nome'] ?? ''),
];
$acao = url('/agenda/' . (int) $c['id'] . '/status');
$ajax = !empty($ajax);
?>
<li class="compromisso tipo-<?= h($c['tipo']) ?><?= $agendado ? '' : ' compromisso-' . h($c['status']) ?>" data-compromisso="<?= (int) $c['id'] ?>">
  <div class="d-flex flex-wrap align-items-start gap-2">
    <div class="flex-grow-1 text-break">
      <div class="fw-semibold"><span class="text-nowrap"><?= h(!empty($comData) ? data_br($c['inicio'], 'd/m') . ' · ' : '') ?><?= h($horario) ?></span>
        <span class="badge selo-tipo tipo-<?= h($c['tipo']) ?>"><?= h($tipoRot) ?></span>
        <?php if (!$agendado): ?><span class="badge text-bg-<?= $c['status'] === 'realizado' ? 'success' : ($c['status'] === 'nao_compareceu' ? 'danger' : 'secondary') ?>"><?= h(CompromissoRepository::STATUS[$c['status']] ?? $c['status']) ?></span><?php endif; ?>
        <?php if ((int) ($c['em_conflito'] ?? 0)): ?><span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Conflito de horário</span><?php endif; ?>
      </div>
      <div class="small">
        <?php if (empty($semCliente) && $c['oportunidade_id'] !== null && $c['contato_nome'] !== null): ?>
        <a class="link-alvo" href="<?= h(url('/oportunidades/' . (int) $c['oportunidade_id'])) ?>"><?= h($c['contato_nome']) ?></a> ·
        <?php elseif ($c['oportunidade_id'] === null): ?>
        <span class="text-body-secondary">Sem cliente</span> ·
        <?php endif; ?>
        <span class="text-body-secondary"><i class="bi bi-person" aria-hidden="true"></i> <?= h($c['responsavel_nome'] ?? 'Sem responsável') ?></span>
      </div>
      <?php if ($c['endereco']): ?><div class="small text-body-secondary"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= h($c['endereco']) ?></div><?php endif; ?>
      <?php if ($c['status'] === 'cancelado' && !empty($c['status_motivo'])): ?><div class="small"><i class="bi bi-info-circle" aria-hidden="true"></i> <?= h($c['status_motivo']) ?></div><?php endif; ?>
      <?php if ($c['observacao']): ?><div class="small texto-anotacao"><?= nl2br(h($c['observacao'])) ?></div><?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-1 acoes-compromisso">
      <?= View::capturar('montagem/_item_agenda', ['c' => $c, 'voltar' => $voltar ?? '/agenda']) /* Lote 4: ficha de medição e equipe */ ?>
      <button class="btn btn-outline-secondary" type="button" data-editar-compromisso='<?= h(json_encode($edicao, JSON_UNESCAPED_UNICODE)) ?>' aria-label="Editar compromisso: <?= h($tipoRot . ' ' . $horario) ?>" title="Editar"><i class="bi bi-pencil" aria-hidden="true"></i></button>
      <?php if ($agendado): ?>
      <form method="post" action="<?= h($acao) ?>" class="d-flex flex-wrap gap-1"<?= $ajax ? ' data-ajax' : '' ?>>
        <?= Csrf::campo() ?>
        <input type="hidden" name="voltar" value="<?= h($voltar ?? '/agenda') ?>">
        <?php if ($comecou): ?>
        <button class="btn btn-success" type="submit" name="status" value="realizado" aria-label="Marcar como realizado: <?= h($tipoRot . ' ' . $horario) ?>"><i class="bi bi-check-lg" aria-hidden="true"></i><span class="d-none d-sm-inline">Realizado</span></button>
        <button class="btn btn-outline-danger" type="submit" name="status" value="nao_compareceu" aria-label="Marcar não compareceu: <?= h($tipoRot . ' ' . $horario) ?>"><i class="bi bi-person-x" aria-hidden="true"></i><span class="d-none d-sm-inline">Não compareceu</span></button>
        <?php endif; ?>
        <button class="btn btn-outline-secondary" type="submit" name="status" value="cancelado" data-confirmar="Cancelar este compromisso?" aria-label="Cancelar compromisso: <?= h($tipoRot . ' ' . $horario) ?>"><i class="bi bi-x-lg" aria-hidden="true"></i><span class="d-none d-sm-inline">Cancelar</span></button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</li>

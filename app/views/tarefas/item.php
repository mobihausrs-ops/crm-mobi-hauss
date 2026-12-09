<?php
// Uma tarefa (tela Tarefas e aba Tarefas da ficha). Espera $t; $semOportunidade = true esconde o nome do cliente.
$concluida = $t['concluida_em'] !== null;
$atrasada = !$concluida && $t['vence_em'] !== null && $t['vence_em'] < agora_utc();
$dadosEdicao = [
    'id' => (int) $t['id'], 'titulo' => $t['titulo'], 'tipo' => $t['tipo'], 'descricao' => (string) $t['descricao'],
    'vence' => $t['vence_em'] ? data_br($t['vence_em'], 'Y-m-d\TH:i') : '', 'oportunidade_id' => $t['oportunidade_id'] !== null ? (int) $t['oportunidade_id'] : null,
    'nome' => (string) ($t['contato_nome'] ?? ''),
];
?>
<li class="list-group-item tarefa<?= $concluida ? ' tarefa-concluida' : '' ?>">
  <div class="d-flex flex-wrap align-items-start gap-2">
    <div class="flex-grow-1 text-break">
      <div class="fw-semibold"><?= $concluida ? '<span class="visually-hidden">Concluída: </span>' : '' ?><?= h($t['titulo']) ?></div>
      <div class="small d-flex flex-wrap gap-1 align-items-center mt-1">
        <span class="badge text-bg-light border"><?= h(TarefaRepository::TIPOS[$t['tipo']] ?? 'Outro') ?></span>
        <?php if ($t['origem'] === 'automatica'): ?><span class="badge text-bg-info">Automática</span><?php endif; ?>
        <?php if ($atrasada): ?><span class="badge text-bg-danger">Atrasada</span><?php endif; ?>
        <span class="<?= $atrasada ? 'text-danger fw-semibold' : 'text-body-secondary' ?>">
          <?= $concluida ? 'Concluída em ' . h(data_br($t['concluida_em'])) : 'Vence ' . h(data_br($t['vence_em'])) ?>
        </span>
        <?php if (empty($semOportunidade) && !empty($t['lead_restrito']) && $t['contato_nome'] !== null): ?>
        <span class="text-body-secondary">·</span>
        <span><?= h($t['contato_nome']) ?></span>
        <?php if (!empty($t['lead_etapa'])): ?><span class="badge text-bg-light border"><?= h($t['lead_etapa']) ?></span><?php endif; ?>
        <span class="text-body-secondary">(lead de outro vendedor)</span>
        <?php elseif (empty($semOportunidade) && $t['oportunidade_id'] !== null && $t['contato_nome'] !== null): ?>
        <span class="text-body-secondary">·</span>
        <a href="<?= h(url('/oportunidades/' . (int) $t['oportunidade_id'])) ?>" data-abrir-ficha-id="<?= (int) $t['oportunidade_id'] ?>" class="link-alvo"><?= h($t['contato_nome']) ?></a>
        <?php endif; ?>
        <?php if (Acesso::ehGestor() && $t['responsavel']): ?><span class="text-body-secondary">· <?= h($t['responsavel']) ?></span><?php endif; ?>
      </div>
      <?php if ($t['descricao']): ?><div class="small mt-1 texto-anotacao"><?= nl2br(h($t['descricao'])) ?></div><?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-1 acoes-tarefa">
      <?php if (!$concluida && !empty($t['conversa_id'])): ?>
      <a class="btn btn-outline-success" href="<?= h(url('/conversas?c=' . (int) $t['conversa_id'])) ?>" aria-label="Abrir conversa: <?= h($t['contato_nome']) ?>" title="Abrir conversa"><i class="bi bi-chat-dots" aria-hidden="true"></i></a>
      <?php elseif (!$concluida && !empty($t['whatsapp'])): ?>
      <a class="btn btn-outline-success" href="<?= h(Telefone::linkWhatsapp($t['whatsapp'])) ?>" target="_blank" rel="noopener" aria-label="Abrir no WhatsApp: <?= h($t['contato_nome']) ?>" title="Abrir no WhatsApp"><i class="bi bi-whatsapp" aria-hidden="true"></i></a>
      <?php endif; ?>
      <?php if ($concluida): ?>
      <button class="btn btn-outline-secondary" type="button" data-reabrir-tarefa="<?= h(url('/tarefas/' . (int) $t['id'] . '/reabrir')) ?>">Reabrir</button>
      <?php else: ?>
      <button class="btn btn-outline-secondary" type="button" data-editar-tarefa='<?= h(json_encode($dadosEdicao, JSON_UNESCAPED_UNICODE)) ?>' aria-label="Editar tarefa: <?= h($t['titulo']) ?>" title="Editar"><i class="bi bi-pencil" aria-hidden="true"></i></button>
      <button class="btn btn-success" type="button" data-concluir-tarefa="<?= h(url('/tarefas/' . (int) $t['id'] . '/concluir')) ?>" aria-label="Concluir tarefa: <?= h($t['titulo']) ?>"><i class="bi bi-check-lg" aria-hidden="true"></i><span class="d-none d-sm-inline">Concluir</span></button>
      <?php endif; ?>
    </div>
  </div>
</li>

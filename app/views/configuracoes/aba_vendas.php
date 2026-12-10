<?php
// Configurações > Padrões de venda (só gestor). $usuariosAtivos, $vendedorPadrao, $vendedorEfetivo, $itensQualificacao
?>
<form method="post" action="<?= h(url('/configuracoes/vendas/salvar')) ?>" class="card">
  <?= Csrf::campo() ?>
  <div class="card-body">
    <h2 class="h5">Vendedor padrão dos leads novos</h2>
    <p class="text-body-secondary small">Todo lead novo (WhatsApp, cadastro rápido feito pelo gestor e formulários) entra com este responsável, que vê o lead e recebe o alerta de lead sem atendimento. Leads que estão sem responsável também passam para ele. Quando um vendedor cadastra o lead, o lead fica com quem cadastrou.</p>
    <div class="mb-4">
      <label class="form-label" for="vendedorPadrao">Vendedor padrão (a atendente)</label>
      <select class="form-select" id="vendedorPadrao" name="vendedor_padrao_id" aria-describedby="vendedorPadraoAjuda">
        <option value="0"<?= $vendedorPadrao === 0 ? ' selected' : '' ?>>Ninguém escolhido (vai para o gestor)</option>
        <?php $ativoIds = array_map(static fn($u) => (int) $u['id'], $usuariosAtivos); ?>
        <?php if ($vendedorPadrao > 0 && !in_array($vendedorPadrao, $ativoIds, true)): ?>
        <option value="<?= $vendedorPadrao ?>" selected>Usuário escolhido está desativado (vale o gestor)</option>
        <?php endif; ?>
        <?php foreach ($usuariosAtivos as $u): ?>
        <option value="<?= (int) $u['id'] ?>"<?= (int) $u['id'] === $vendedorPadrao ? ' selected' : '' ?>><?= h($u['nome']) ?> (<?= h($u['perfil'] === 'gestor' ? 'gestor' : 'vendedor') ?>)</option>
        <?php endforeach; ?>
      </select>
      <?php $efetivo = array_values(array_filter($usuariosAtivos, static fn($u) => (int) $u['id'] === (int) $vendedorEfetivo))[0]['nome'] ?? null; ?>
      <div class="form-text" id="vendedorPadraoAjuda">Hoje os leads novos vão para: <strong><?= h($efetivo ?? 'ninguém (não há gestor ativo)') ?></strong>.</div>
    </div>

    <h2 class="h5">Checklist de qualificação</h2>
    <p class="text-body-secondary small">Um item por linha (até <?= Qualificacao::MAX_ITENS ?>). Para marcar o lead como qualificado (pela etapa ou pela ficha), todos os itens precisam estar marcados na ficha; ao completar o checklist, o lead passa a qualificado e o evento "Lead qualificado" vai para a Meta. Deixe vazio para não exigir checklist.</p>
    <div class="mb-3">
      <label class="form-label" for="itensQual">Itens do checklist</label>
      <textarea class="form-control" id="itensQual" name="qualificacao_itens" rows="5" maxlength="3000"><?= h(implode("\n", $itensQualificacao)) ?></textarea>
      <div class="form-text">Mudar o texto de um item desmarca esse item nas fichas que já tinham marcado.</div>
    </div>
    <button class="btn btn-primary" type="submit">Salvar</button>
  </div>
</form>

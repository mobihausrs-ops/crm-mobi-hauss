<?php
// Configurações > Padrões de venda (só gestor). $usuariosAtivos, $vendedorPadrao, $vendedorEfetivo, $itensQualificacao
// Lote 2: $lote2 (migration 015 aplicada), $descontoMax, $logoProposta, $followupMensal
?>
<form method="post" action="<?= h(url('/configuracoes/vendas/salvar')) ?>" class="card" enctype="multipart/form-data">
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
        <option value="<?= (int) $u['id'] ?>"<?= (int) $u['id'] === $vendedorPadrao ? ' selected' : '' ?>><?= h($u['nome']) ?> (<?= h($u['perfil'] === 'gestor' ? 'gestor' : ($u['perfil'] === 'comercial' ? 'comercial' : 'vendedor')) ?>)</option>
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
    <?php if (!empty($lote2)): ?>
    <input type="hidden" name="_lote2" value="1">
    <h2 class="h5 mt-4">Propostas</h2>
    <div class="row g-3 mb-3">
      <div class="col-12 col-md-4">
        <label class="form-label" for="descontoMax">Desconto máximo sem aprovação (%)</label>
        <input class="form-control" id="descontoMax" name="desconto_max_percent" inputmode="decimal" maxlength="6" value="<?= h(str_replace('.', ',', rtrim(rtrim(number_format($descontoMax, 2, '.', ''), '0'), '.'))) ?>" aria-describedby="descontoMaxAjuda">
        <div class="form-text" id="descontoMaxAjuda">Proposta do vendedor com desconto maior fica aguardando a sua aprovação (o sistema calcula o %).</div>
      </div>
      <div class="col-12 col-md-8">
        <label class="form-label" for="logoProposta">Logotipo da proposta (PNG, JPG ou WebP, até 1 MB)</label>
        <?php if ($logoProposta): ?><div class="mb-2"><img src="<?= h($logoProposta) ?>" alt="Logotipo atual" class="doc-logo border rounded p-1 bg-white"></div><?php endif; ?>
        <input type="file" class="form-control" id="logoProposta" name="logo" accept="image/png,image/jpeg,image/webp" aria-describedby="logoAjuda">
        <div class="form-text" id="logoAjuda">Aparece no topo da proposta, com os dados de Configurações &gt; Dados da empresa. Sem logotipo, aparece o nome da empresa.</div>
        <?php if ($logoProposta): ?>
        <div class="form-check mt-1">
          <input class="form-check-input" type="checkbox" id="removerLogo" name="remover_logo" value="1">
          <label class="form-check-label" for="removerLogo">Remover o logotipo</label>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <h2 class="h5">Ciclo longo</h2>
    <div class="form-check form-switch mb-3">
      <input class="form-check-input" type="checkbox" role="switch" id="followupMensal" name="followup_mensal" value="1"<?= $followupMensal ? ' checked' : '' ?>>
      <label class="form-check-label" for="followupMensal">Follow-up mensal depois do último follow-up do orçamento, até o prazo previsto do lead (sem prazo: <?= CicloLongo::MESES_SEM_PRAZO ?> meses)</label>
    </div>
    <?php endif; ?>
    <?= AtualizacaoBanco::pendente() ? '' : View::capturar('configuracoes/_lote3', PadroesLote3::dados($usuariosAtivos)) /* Lote 3: financeiro, comissões e formulário do site */ ?>
    <button class="btn btn-primary" type="submit">Salvar</button>
  </div>
</form>

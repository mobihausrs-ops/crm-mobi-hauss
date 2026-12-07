<?php View::partial('abas_leads', ['ativa' => 'contatos']); ?>
<div class="row g-3">
  <div class="col-12 col-lg-7">
    <form method="post" action="<?= h(url('/contatos/salvar')) ?>" class="card">
      <?= Csrf::campo() ?>
      <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
      <div class="card-header bg-transparent d-flex flex-wrap align-items-center gap-2">
        <h2 class="h6 mb-0 flex-grow-1">Dados do contato</h2>
        <?php if (!empty($conversaId)): ?>
        <a class="btn btn-success" href="<?= h(url('/conversas?c=' . (int) $conversaId)) ?>"><i class="bi bi-chat-dots" aria-hidden="true"></i> Abrir conversa</a>
        <?php else: ?>
        <a class="btn btn-success" href="<?= h(Telefone::linkWhatsapp($c['whatsapp'])) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp" aria-hidden="true"></i> Abrir no WhatsApp</a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <?= View::capturar('contatos/campos', ['c' => $c]) ?>
      </div>
      <div class="card-footer bg-transparent">
        <button class="btn btn-primary" type="submit">Salvar contato</button>
      </div>
    </form>
  </div>
  <div class="col-12 col-lg-5">
    <div class="card mb-3">
      <div class="card-header bg-transparent d-flex align-items-center gap-2">
        <h2 class="h6 mb-0 flex-grow-1">Oportunidades</h2>
        <button class="btn btn-outline-primary" type="button" data-nova-oportunidade
          data-nome="<?= h($c['nome']) ?>" data-whatsapp="<?= h(Telefone::formatar($c['whatsapp'])) ?>" data-cidade="<?= h($c['cidade'] ?? '') ?>">
          <i class="bi bi-plus-lg" aria-hidden="true"></i> Nova
        </button>
      </div>
      <?php if (!$oportunidades): ?>
      <div class="card-body text-body-secondary">Nenhuma oportunidade.</div>
      <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($oportunidades as $o): ?>
        <li class="list-group-item">
          <a class="d-flex align-items-center gap-2 text-decoration-none text-reset link-linha" href="<?= h(url('/oportunidades/' . (int) $o['id'])) ?>">
            <span class="flex-grow-1">
              <span class="fw-semibold"><?= h($o['titulo'] ?: ($o['linha'] ?: 'Oportunidade #' . (int) $o['id'])) ?></span>
              <span class="d-block small text-body-secondary"><?= h($o['funil_nome']) ?> · <?= h($o['etapa_nome']) ?> · <?= h(data_br($o['criado_em'], 'd/m/Y')) ?></span>
            </span>
            <span class="small"><?= h(moeda(in_array($o['etapa_tipo'], ['ganho', 'cancelado'], true) ? $o['valor_venda'] : $o['valor_orcamento'])) ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>

    <?php if (Acesso::ehGestor()): ?>
    <div class="card mb-3">
      <div class="card-body">
        <h2 class="h6">Mesclar com outro contato</h2>
        <p class="small text-body-secondary">Ex.: o casal falando de dois números. As oportunidades e conversas do outro contato vêm para este, e o número dele continua achando este cadastro.</p>
        <form method="post" action="<?= h(url('/contatos/mesclar')) ?>" data-confirmar="Mesclar o contato escolhido neste? Esta ação não pode ser desfeita.">
          <?= Csrf::campo() ?>
          <input type="hidden" name="manter_id" value="<?= (int) $c['id'] ?>">
          <input type="hidden" name="remover_id" id="removerId" value="">
          <label class="form-label" for="buscaMesclar">Buscar o outro contato</label>
          <input class="form-control mb-2" id="buscaMesclar" maxlength="100" autocomplete="off" placeholder="Nome ou telefone" data-busca-contato="#resultadoMesclar" data-busca-url="<?= h(url('/contatos/buscar')) ?>" data-ignorar="<?= (int) $c['id'] ?>">
          <div id="resultadoMesclar" class="list-group mb-2" aria-live="polite"></div>
          <button class="btn btn-outline-primary" type="submit" id="botaoMesclar" disabled>Mesclar neste contato</button>
        </form>
      </div>
    </div>

    <div class="card border-danger">
      <div class="card-body">
        <h2 class="h6 text-danger">Excluir dados a pedido do cliente (LGPD)</h2>
        <p class="small">Apaga de verdade o contato, as oportunidades, anotações, conversas e mensagens. Não dá para desfazer.</p>
        <form method="post" action="<?= h(url('/contatos/' . (int) $c['id'] . '/excluir-lgpd')) ?>">
          <?= Csrf::campo() ?>
          <label class="form-label" for="confirmacaoLgpd">Para confirmar, digite EXCLUIR</label>
          <input class="form-control mb-2" id="confirmacaoLgpd" name="confirmacao" maxlength="20" autocomplete="off" required pattern="EXCLUIR">
          <button class="btn btn-danger" type="submit">Excluir definitivamente</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php
// Seção "Propostas" da ficha (Lote 2, v1.2.0): versões, página da proposta (documento com a marca, imagens, PDF),
// link do cliente para copiar (2.2) e aprovação de desconto (2.4). Espera $op, $propostas, $base, $suf.
// Com a migration 015 ainda pendente (minutos da publicação), mostra só o que já existia na v1.1.
$novo = !AtualizacaoBanco::pendente();
$id = (int) $op['id'];
$rotulos = ['rascunho' => 'Rascunho', 'enviada' => 'Enviada', 'aceita' => 'Aceita', 'recusada' => 'Recusada', 'substituida' => 'Substituída'];
$limite = $novo ? DescontoAprovacao::limite() : null;
$somaAmb = AmbienteRepository::soma($id);
$linkFeito = false; // link do cliente só na versão enviada mais nova
$validadePadrao = (new DateTimeImmutable(Periodo::hojeLocal()))->modify('+15 days')->format('Y-m-d');
?>
<section class="mb-4" aria-labelledby="prop<?= $suf ?>">
  <h3 class="h6" id="prop<?= $suf ?>">Propostas <span class="text-body-secondary fw-normal">· orçamento atual <?= h(moeda($op['valor_orcamento'])) ?></span></h3>
  <?php if ($propostas): ?>
  <ul class="list-group mb-2">
    <?php foreach ($propostas as $p): $pid = (int) $p['id']; $pBase = $base . '/propostas/' . $pid; $apv = $p['aprovacao_status'] ?? null; ?>
    <li class="list-group-item small">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="fw-semibold">v<?= (int) $p['versao'] ?></span>
        <span class="badge text-bg-light border"><?= h($rotulos[$p['status']] ?? $p['status']) ?></span>
        <?php if ($apv === 'pendente'): ?><span class="badge text-bg-warning">Aguardando aprovação</span><?php elseif ($apv === 'recusada'): ?><span class="badge text-bg-danger">Desconto recusado</span><?php endif; ?>
        <?php if (!empty($p['aceite_em'])): ?><span class="badge text-bg-success">Aceita online</span><?php endif; ?>
        <span><?= h(moeda($p['valor_final'])) ?><?= (float) $p['desconto'] > 0 ? ' (desconto ' . h(moeda($p['desconto'])) . ($novo ? ', ' . h(DescontoAprovacao::pct(DescontoAprovacao::percentual((string) $p['valor'], (string) $p['desconto']))) : '') . ')' : '' ?></span>
        <span class="text-body-secondary"><?= $p['enviada_em'] ? 'enviada ' . h(data_br($p['enviada_em'], 'd/m/Y')) : 'não enviada' ?><?= $p['valida_ate'] ? ' · válida até ' . h(date('d/m/Y', strtotime($p['valida_ate']))) : '' ?></span>
        <span class="ms-auto d-flex flex-wrap gap-2">
          <?php if ($novo): ?><a class="link-alvo" href="<?= h($pBase) ?>"><i class="bi bi-file-earmark-richtext" aria-hidden="true"></i> Abrir</a><?php endif; ?>
          <?php if ($p['arquivo']): ?><a class="link-alvo" href="<?= h($pBase . '/arquivo') ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF</a><?php endif; ?>
        </span>
      </div>
      <?php if ($novo && $apv === 'pendente' && Acesso::ehGestor()): ?>
      <div class="d-flex flex-wrap gap-2 mt-1">
        <form method="post" action="<?= h($pBase . '/aprovar') ?>" data-ajax><?= Csrf::campo() ?><button class="btn btn-sm btn-success btn-sm-alvo" type="submit">Aprovar desconto</button></form>
        <form method="post" action="<?= h($pBase . '/recusar') ?>" data-ajax data-confirmar="Recusar o desconto? O vendedor precisará fazer uma nova versão."><?= Csrf::campo() ?><button class="btn btn-sm btn-outline-danger btn-sm-alvo" type="submit">Recusar</button></form>
      </div>
      <?php endif; ?>
      <?php if ($novo && !$linkFeito && in_array($p['status'], ['enviada', 'aceita'], true) && !DescontoAprovacao::bloqueada($p)): ?>
      <?php $linkFeito = true; $token = PropostaLink::token($p); $imp = PropostaLink::impedimento($p); ?>
      <div class="mt-2">
        <?php if ($token !== null && $imp === null): ?>
        <label class="form-label small mb-1" for="link<?= $suf ?>">Link do cliente (copie e envie pelo WhatsApp)</label>
        <div class="input-group">
          <input class="form-control" id="link<?= $suf ?>" value="<?= h(PropostaLink::url($token)) ?>" readonly>
          <button class="btn btn-outline-primary" type="button" data-copiar="#link<?= $suf ?>"><i class="bi bi-clipboard" aria-hidden="true"></i> Copiar</button>
        </div>
        <?php elseif ($imp === null): ?>
        <form method="post" action="<?= h($pBase . '/link') ?>" data-ajax><?= Csrf::campo() ?><button class="btn btn-outline-primary" type="submit"><i class="bi bi-link-45deg" aria-hidden="true"></i> Gerar link para o cliente aceitar</button></form>
        <?php else: ?>
        <div class="text-body-secondary"><?= h($imp) ?></div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <details>
    <summary class="link-alvo">Nova versão da proposta</summary>
    <form method="post" action="<?= h($base . '/propostas/salvar') ?>" data-ajax enctype="multipart/form-data" class="row g-2 mt-1" data-desconto-limite="<?= $limite !== null ? h((string) $limite) : '' ?>">
      <?= Csrf::campo() ?>
      <div class="col-6 col-sm-3">
        <label class="form-label small mb-1" for="pValor<?= $suf ?>">Valor (Promob)</label>
        <input class="form-control" id="pValor<?= $suf ?>" name="valor" inputmode="decimal" maxlength="20" required placeholder="0,00" value="<?= $somaAmb !== null ? h(number_format((float) $somaAmb, 2, ',', '.')) : '' ?>" data-campo-valor>
      </div>
      <div class="col-6 col-sm-3">
        <label class="form-label small mb-1" for="pDesc<?= $suf ?>">Desconto (R$)</label>
        <input class="form-control" id="pDesc<?= $suf ?>" name="desconto" inputmode="decimal" maxlength="20" placeholder="0,00" data-campo-desconto aria-describedby="pDescInfo<?= $suf ?>">
      </div>
      <div class="col-6 col-sm-3">
        <label class="form-label small mb-1" for="pVal<?= $suf ?>">Válida até</label>
        <input type="date" class="form-control" id="pVal<?= $suf ?>" name="valida_ate" value="<?= h($validadePadrao) ?>">
      </div>
      <div class="col-6 col-sm-3">
        <label class="form-label small mb-1" for="pStatus<?= $suf ?>">Situação</label>
        <select class="form-select" id="pStatus<?= $suf ?>" name="status">
          <option value="enviada">Enviada</option>
          <option value="rascunho">Rascunho</option>
          <option value="aceita">Aceita</option>
          <option value="recusada">Recusada</option>
        </select>
      </div>
      <div class="col-12 small" id="pDescInfo<?= $suf ?>" data-desconto-info aria-live="polite"><?= $limite !== null ? 'Desconto acima de ' . h(DescontoAprovacao::pct($limite)) . ' precisa da aprovação do gestor.' : '' ?></div>
      <?php if ($novo): ?>
      <div class="col-12">
        <label class="form-label small mb-1" for="pCond<?= $suf ?>">Condições de pagamento (aparece para o cliente)</label>
        <textarea class="form-control" id="pCond<?= $suf ?>" name="condicoes_pagamento" rows="2" maxlength="2000" placeholder="Ex.: entrada de 30% e saldo em 10x no cartão"></textarea>
      </div>
      <?php endif; ?>
      <div class="col-12">
        <label class="form-label small mb-1" for="pArq<?= $suf ?>">Arquivo PDF (opcional, até 10 MB)</label>
        <input type="file" class="form-control" id="pArq<?= $suf ?>" name="arquivo" accept="application/pdf,.pdf">
      </div>
      <div class="col-12">
        <label class="form-label small mb-1" for="pObs<?= $suf ?>">Observação interna (o cliente não vê)</label>
        <input class="form-control" id="pObs<?= $suf ?>" name="observacao" maxlength="2000">
      </div>
      <?php if ($novo): ?><div class="col-12 small text-body-secondary">Os ambientes e valores acima entram no documento desta versão. Depois de salvar, use "Abrir" para anexar renders e fotos, salvar em PDF e gerar o link do cliente.</div><?php endif; ?>
      <div class="col-12"><button class="btn btn-outline-primary" type="submit">Salvar proposta</button></div>
    </form>
  </details>
</section>

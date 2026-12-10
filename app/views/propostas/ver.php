<?php
// Lote 2 (2.1, 2.2, 2.4): página da proposta. $op, $p, $contato, $imagens, $respostas, $link, $impedimento,
// $situacaoCliente, $limite, $aprovador
$id = (int) $op['id'];
$pid = (int) $p['id'];
$base = url("/oportunidades/$id/propostas/$pid");
$pct = (float) ($p['desconto_percentual'] ?? DescontoAprovacao::percentual((string) $p['valor'], (string) $p['desconto']));
$rotulos = ['rascunho' => 'Rascunho', 'enviada' => 'Enviada', 'aceita' => 'Aceita', 'recusada' => 'Recusada', 'substituida' => 'Substituída'];
$bloqueada = DescontoAprovacao::bloqueada($p);
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <a class="btn btn-outline-secondary" href="<?= h(url('/oportunidades/' . $id)) ?>"><i class="bi bi-arrow-left" aria-hidden="true"></i> Lead</a>
  <h1 class="h4 mb-0 flex-grow-1">Proposta v<?= (int) $p['versao'] ?> · <?= h($contato['nome']) ?></h1>
  <a class="btn btn-primary" href="<?= h($base . '/imprimir') ?>"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Ver e salvar PDF</a>
</div>

<div class="row g-3">
  <div class="col-12 col-lg-6">
    <section class="card mb-3" aria-labelledby="tSit">
      <div class="card-body">
        <h2 class="h6" id="tSit">Situação</h2>
        <p class="mb-2">
          <span class="badge text-bg-light border"><?= h($rotulos[$p['status']] ?? $p['status']) ?></span>
          <?php if ($p['aprovacao_status'] === 'pendente'): ?><span class="badge text-bg-warning">Aguardando aprovação do desconto</span><?php endif; ?>
          <?php if ($p['aprovacao_status'] === 'recusada'): ?><span class="badge text-bg-danger">Desconto recusado</span><?php endif; ?>
          <?php if ($p['aprovacao_status'] === 'aprovada'): ?><span class="badge text-bg-success">Desconto aprovado<?= $aprovador ? ' por ' . h($aprovador) : '' ?></span><?php endif; ?>
          <?php if ($p['aceite_em']): ?><span class="badge text-bg-success">Aceita online em <?= h(data_br($p['aceite_em'])) ?></span><?php endif; ?>
        </p>
        <dl class="row small mb-2">
          <dt class="col-6">Valor</dt><dd class="col-6 text-end"><?= h(moeda($p['valor'])) ?></dd>
          <dt class="col-6">Desconto</dt><dd class="col-6 text-end"><?= h(moeda($p['desconto'])) ?> (<?= h(DescontoAprovacao::pct($pct)) ?>)</dd>
          <dt class="col-6">Valor final</dt><dd class="col-6 text-end fw-semibold"><?= h(moeda($p['valor_final'])) ?></dd>
          <dt class="col-6">Válida até</dt><dd class="col-6 text-end"><?= $p['valida_ate'] ? h(date('d/m/Y', strtotime((string) $p['valida_ate']))) : '—' ?></dd>
        </dl>
        <p class="small text-body-secondary mb-2">Limite de desconto sem aprovação: <?= h(DescontoAprovacao::pct($limite)) ?>.</p>
        <?php if (!empty($p['observacao'])): ?><p class="small mb-2"><strong>Observação interna:</strong> <?= nl2br(h($p['observacao'])) ?></p><?php endif; ?>

        <?php if ($p['aprovacao_status'] === 'pendente' && Acesso::ehGestor()): ?>
        <div class="d-flex flex-wrap gap-2 mb-2">
          <form method="post" action="<?= h($base . '/aprovar') ?>"><?= Csrf::campo() ?><button class="btn btn-success" type="submit"><i class="bi bi-check-lg" aria-hidden="true"></i> Aprovar desconto</button></form>
          <form method="post" action="<?= h($base . '/recusar') ?>" data-confirmar="Recusar o desconto? O vendedor precisará fazer uma nova versão."><?= Csrf::campo() ?><button class="btn btn-outline-danger" type="submit"><i class="bi bi-x-lg" aria-hidden="true"></i> Recusar</button></form>
        </div>
        <?php endif; ?>

        <?php if ($p['status'] !== 'substituida' && !$bloqueada): ?>
        <form method="post" action="<?= h($base . '/situacao') ?>" class="d-flex flex-wrap gap-2">
          <?= Csrf::campo() ?>
          <input type="hidden" name="voltar" value="proposta">
          <?php if ($p['status'] !== 'enviada' && $p['status'] !== 'aceita'): ?><button class="btn btn-outline-primary" type="submit" name="status" value="enviada">Marcar como enviada</button><?php endif; ?>
          <?php if ($p['status'] !== 'aceita'): ?><button class="btn btn-outline-success" type="submit" name="status" value="aceita" data-confirmar="Marcar como aceita pelo cliente?">Marcar aceita</button><?php endif; ?>
          <?php if ($p['status'] !== 'recusada'): ?><button class="btn btn-outline-secondary" type="submit" name="status" value="recusada" data-confirmar="Marcar como recusada pelo cliente?">Marcar recusada</button><?php endif; ?>
        </form>
        <?php endif; ?>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tLink">
      <div class="card-body">
        <h2 class="h6" id="tLink">Link para o cliente aceitar</h2>
        <?php if ($link): ?>
        <label class="form-label small" for="linkCliente">Copie e envie ao cliente (o envio é feito por você; o sistema não manda mensagem)</label>
        <div class="input-group mb-2">
          <input class="form-control" id="linkCliente" value="<?= h($link) ?>" readonly>
          <button class="btn btn-outline-primary" type="button" data-copiar="#linkCliente"><i class="bi bi-clipboard" aria-hidden="true"></i> Copiar</button>
        </div>
        <?php if ($p['status'] !== 'aceita'): ?>
        <form method="post" action="<?= h($base . '/link') ?>" data-confirmar="Gerar um link novo? O link enviado antes deixa de funcionar.">
          <?= Csrf::campo() ?><input type="hidden" name="voltar" value="proposta"><input type="hidden" name="novo" value="1">
          <button class="btn btn-link px-0" type="submit">Gerar novo link (cancela o anterior)</button>
        </form>
        <?php endif; ?>
        <?php elseif ($impedimento !== null): ?>
        <p class="small text-body-secondary mb-0"><?= h($impedimento) ?></p>
        <?php else: ?>
        <form method="post" action="<?= h($base . '/link') ?>">
          <?= Csrf::campo() ?><input type="hidden" name="voltar" value="proposta">
          <button class="btn btn-primary" type="submit"><i class="bi bi-link-45deg" aria-hidden="true"></i> Gerar link</button>
        </form>
        <?php endif; ?>
        <?php if ($link && $situacaoCliente !== 'ok'): ?><p class="small text-body-secondary mt-2 mb-0">Hoje o cliente vê: <?= h(['aceita' => 'proposta aceita', 'substituida' => 'aviso de versão nova', 'vencida' => 'aviso de proposta vencida', 'indisponivel' => 'proposta indisponível'][$situacaoCliente] ?? $situacaoCliente) ?>.</p><?php endif; ?>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tResp">
      <div class="card-body">
        <h2 class="h6" id="tResp">Respostas do cliente</h2>
        <?php if (!$respostas): ?><p class="small text-body-secondary mb-0">Nenhuma resposta pelo link ainda.</p><?php endif; ?>
        <ul class="list-unstyled mb-0">
          <?php foreach ($respostas as $r): ?>
          <li class="mb-2 small">
            <strong><?= $r['tipo'] === 'aceite' ? 'Aceitou' : 'Pediu ajuste' ?></strong> em <?= h(data_br($r['criado_em'])) ?> <span class="text-body-secondary">(IP <?= h($r['ip']) ?>)</span>
            <?php if ($r['comentario']): ?><div class="texto-anotacao"><?= nl2br(h($r['comentario'])) ?></div><?php endif; ?>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>
  </div>

  <div class="col-12 col-lg-6">
    <section class="card mb-3" aria-labelledby="tImg">
      <div class="card-body">
        <h2 class="h6" id="tImg">Imagens do projeto (renders e fotos)</h2>
        <?php if ($imagens): ?>
        <div class="grade-imagens mb-3">
          <?php foreach ($imagens as $img): ?>
          <figure class="mb-0">
            <img src="<?= h($base . '/imagens/' . (int) $img['id']) ?>" alt="<?= h($img['legenda'] ?: 'Imagem do projeto') ?>" loading="lazy">
            <figcaption class="d-flex align-items-center gap-1">
              <span class="small text-truncate flex-grow-1"><?= h($img['legenda'] ?? '') ?></span>
              <?php if (empty($p['aceite_em'])): ?>
              <form method="post" action="<?= h($base . '/imagens/apagar') ?>" data-confirmar="Remover esta imagem da proposta?">
                <?= Csrf::campo() ?><input type="hidden" name="imagem_id" value="<?= (int) $img['id'] ?>">
                <button class="btn btn-icone text-danger" type="submit" aria-label="Remover imagem"><i class="bi bi-trash" aria-hidden="true"></i></button>
              </form>
              <?php endif; ?>
            </figcaption>
          </figure>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($p['status'] !== 'substituida' && empty($p['aceite_em']) && count($imagens) < PropostaImagens::MAX_POR_PROPOSTA): ?>
        <form method="post" action="<?= h($base . '/imagens') ?>" enctype="multipart/form-data" class="row g-2">
          <?= Csrf::campo() ?>
          <div class="col-12">
            <label class="form-label small mb-1" for="imgArq">Imagens JPG, PNG ou WebP (até 8 MB cada, <?= PropostaImagens::MAX_POR_PROPOSTA ?> por proposta)</label>
            <input type="file" class="form-control" id="imgArq" name="imagens[]" accept="image/jpeg,image/png,image/webp" multiple required>
          </div>
          <div class="col-12">
            <label class="form-label small mb-1" for="imgLeg">Legenda (opcional, vale para as imagens deste envio)</label>
            <input class="form-control" id="imgLeg" name="legenda" maxlength="150" placeholder="Ex.: Cozinha - vista da janela">
          </div>
          <div class="col-12"><button class="btn btn-outline-primary" type="submit"><i class="bi bi-upload" aria-hidden="true"></i> Enviar imagens</button></div>
        </form>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

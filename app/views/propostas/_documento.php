<?php
// Lote 2 (2.1): documento da proposta com a marca da loja (impressão e link do cliente).
// Espera PropostaDocumento::dados(): $p, $clienteNome, $ambientesDoc, $empresa, $logo, $imagens, $percentual
$e = $empresa;
$local = trim($e['empresa_cidade'] . ($e['empresa_uf'] !== '' ? '/' . $e['empresa_uf'] : ''), '/');
$data = $p['enviada_em'] ?: $p['criado_em'];
?>
<article class="doc-proposta">
  <header class="doc-cabecalho">
    <div class="doc-marca">
      <?php if ($logo): ?>
      <img src="<?= h($logo) ?>" alt="<?= h($e['empresa_nome']) ?>" class="doc-logo">
      <?php else: ?>
      <div class="doc-nome-loja"><?= h($e['empresa_nome']) ?></div>
      <?php endif; ?>
    </div>
    <div class="doc-loja small">
      <?php if ($logo): ?><div class="fw-semibold"><?= h($e['empresa_nome']) ?></div><?php endif; ?>
      <?php if ($e['empresa_endereco'] !== ''): ?><div><?= h($e['empresa_endereco']) ?></div><?php endif; ?>
      <?php if ($local !== ''): ?><div><?= h($local) ?></div><?php endif; ?>
      <?php if ($e['empresa_whatsapp'] !== ''): ?><div>WhatsApp <?= h(Telefone::formatar($e['empresa_whatsapp'])) ?></div><?php endif; ?>
      <?php if ($e['empresa_email'] !== ''): ?><div><?= h($e['empresa_email']) ?></div><?php endif; ?>
      <?php if ($e['empresa_cnpj'] !== ''): ?><div>CNPJ <?= h($e['empresa_cnpj']) ?></div><?php endif; ?>
    </div>
  </header>

  <div class="doc-titulo">
    <h1 class="h4 mb-1">Proposta comercial <span class="text-body-secondary">v<?= (int) $p['versao'] ?></span></h1>
    <div class="small">
      Cliente: <strong><?= h($clienteNome) ?></strong>
      · Data: <?= h(data_br($data, 'd/m/Y')) ?>
      <?php if ($p['valida_ate']): ?>· Válida até <strong><?= h(date('d/m/Y', strtotime((string) $p['valida_ate']))) ?></strong><?php endif; ?>
    </div>
  </div>

  <?php if ($ambientesDoc): ?>
  <h2 class="h6 doc-secao">Ambientes</h2>
  <table class="table table-sm doc-tabela">
    <thead><tr><th scope="col">Ambiente</th><th scope="col" class="text-end">Valor</th></tr></thead>
    <tbody>
      <?php foreach ($ambientesDoc as $a): ?>
      <tr>
        <td><?= h($a['linha'] ?? 'Ambiente') ?><?php if (!empty($a['descricao'])): ?><div class="small text-body-secondary"><?= h($a['descricao']) ?></div><?php endif; ?></td>
        <td class="text-end text-nowrap"><?= $a['valor'] !== null && $a['valor'] !== '' ? h(moeda($a['valor'])) : '—' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <table class="table table-sm doc-totais">
    <tbody>
      <tr><th scope="row">Valor do projeto</th><td class="text-end text-nowrap"><?= h(moeda($p['valor'])) ?></td></tr>
      <?php if ((float) $p['desconto'] > 0): ?>
      <tr><th scope="row">Desconto (<?= h(DescontoAprovacao::pct($percentual)) ?>)</th><td class="text-end text-nowrap">− <?= h(moeda($p['desconto'])) ?></td></tr>
      <?php endif; ?>
      <tr class="doc-total"><th scope="row">Valor final</th><td class="text-end text-nowrap"><?= h(moeda($p['valor_final'])) ?></td></tr>
    </tbody>
  </table>

  <?php if (!empty($p['condicoes_pagamento'])): ?>
  <h2 class="h6 doc-secao">Condições de pagamento</h2>
  <p class="doc-texto"><?= nl2br(h($p['condicoes_pagamento'])) ?></p>
  <?php endif; ?>

  <?php if ($imagens): ?>
  <h2 class="h6 doc-secao">Projeto</h2>
  <div class="doc-imagens">
    <?php foreach ($imagens as $i => $img): ?>
    <figure class="doc-figura">
      <img src="<?= h($img['url']) ?>" alt="<?= h($img['legenda'] !== '' ? $img['legenda'] : 'Imagem ' . ($i + 1) . ' do projeto') ?>" loading="lazy">
      <?php if ($img['legenda'] !== ''): ?><figcaption class="small text-body-secondary"><?= h($img['legenda']) ?></figcaption><?php endif; ?>
    </figure>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <footer class="doc-rodape small text-body-secondary">
    <?php if ($p['valida_ate']): ?>Proposta válida até <?= h(date('d/m/Y', strtotime((string) $p['valida_ate']))) ?>. <?php endif; ?>
    <?= h($e['empresa_nome']) ?>
  </footer>
</article>

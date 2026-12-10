<?php
// Lote 2 (2.2): página pública da proposta (link do cliente). Só o primeiro nome do cliente e a proposta.
// $situacao: ok | aceita | substituida | vencida | indisponivel | erro; $doc = dados do documento (ok/aceita)
$msgs = [
    'substituida' => ['Esta proposta foi atualizada', 'A loja preparou uma versão mais nova desta proposta. Peça o link atualizado ao seu vendedor.'],
    'vencida' => ['Esta proposta venceu', 'O prazo de validade desta proposta terminou. Fale com o seu vendedor para receber uma proposta atualizada.'],
    'indisponivel' => ['Proposta indisponível', 'Esta proposta não está disponível para aceite agora. Fale com o seu vendedor.'],
];
?>
<main class="container py-3 caixa-proposta">
  <?php View::partial('flash'); ?>
  <?php if ($situacao === 'erro' || isset($msgs[$situacao])): ?>
  <?php [$t, $m] = $situacao === 'erro' ? [$titulo, $mensagem] : $msgs[$situacao]; ?>
  <div class="text-center marca mt-4"><?= h(ConfiguracaoRepository::get('empresa_nome', '') ?: 'Mobi Hauss') ?></div>
  <div class="card mt-3">
    <div class="card-body text-center py-5">
      <i class="bi bi-file-earmark-text fs-1 text-body-secondary" aria-hidden="true"></i>
      <h1 class="h4 mt-2"><?= h($t) ?></h1>
      <p class="mb-0"><?= h($m) ?></p>
    </div>
  </div>
  <?php else: ?>
  <p class="lead mb-2 no-print">Olá, <?= h($nomeCliente) ?>! Esta é a sua proposta.</p>
  <?php if ($situacao === 'aceita'): ?>
  <div class="alert alert-success d-flex gap-2 align-items-start" role="status">
    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
    <div>Proposta aceita<?= $p['aceite_em'] ? ' em ' . h(data_br($p['aceite_em'])) : '' ?>. A loja vai falar com você para confirmar o contrato e a entrada.</div>
  </div>
  <?php endif; ?>
  <div class="d-flex justify-content-end mb-2 no-print">
    <button type="button" class="btn btn-outline-secondary" data-imprimir><i class="bi bi-download" aria-hidden="true"></i> Salvar como PDF</button>
  </div>
  <?= View::capturar('propostas/_documento', $doc) ?>

  <?php if ($situacao === 'ok'): ?>
  <section class="card mt-3 no-print" aria-labelledby="tituloResposta">
    <div class="card-body">
      <h2 class="h5" id="tituloResposta">O que você achou?</h2>
      <form method="post" action="<?= h(url('/proposta/responder')) ?>" class="mb-4">
        <?= Csrf::campo() ?>
        <input type="hidden" name="t" value="<?= h($token) ?>">
        <input type="hidden" name="acao" value="aceitar">
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" id="confirmo" name="confirmo" value="1" required>
          <label class="form-check-label" for="confirmo">Li e aceito esta proposta (v<?= (int) $p['versao'] ?>, <?= h(moeda($p['valor_final'])) ?>)</label>
        </div>
        <button class="btn btn-success btn-lg w-100" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Aceitar proposta</button>
        <div class="form-text">O aceite registra a data, a hora e o endereço de internet (IP). O contrato e a entrada são confirmados depois com a loja.</div>
      </form>
      <form method="post" action="<?= h(url('/proposta/responder')) ?>">
        <?= Csrf::campo() ?>
        <input type="hidden" name="t" value="<?= h($token) ?>">
        <input type="hidden" name="acao" value="ajuste">
        <label class="form-label" for="comentario">Quer mudar alguma coisa? (opcional)</label>
        <textarea class="form-control mb-2" id="comentario" name="comentario" rows="3" maxlength="1000" placeholder="Ex.: trocar a cor do armário, rever a forma de pagamento"></textarea>
        <button class="btn btn-outline-primary w-100" type="submit"><i class="bi bi-pencil-square" aria-hidden="true"></i> Pedir ajuste</button>
      </form>
    </div>
  </section>
  <?php endif; ?>
  <?php endif; ?>
</main>

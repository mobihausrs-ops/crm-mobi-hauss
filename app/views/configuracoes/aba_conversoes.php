<?php
$selo = static fn(bool $ok, string $sim = 'preenchido', string $nao = 'não preenchido'): string => $ok
    ? '<span class="badge text-bg-success">' . h($sim) . '</span>'
    : '<span class="badge text-bg-warning">' . h($nao) . '</span>';
?>
<?php if ($alerta && in_array($alerta['tipo'], ['token', 'permissao'], true)): ?>
<div class="alert alert-danger" role="alert"><strong><?= $alerta['tipo'] === 'permissao' ? 'O token não tem permissão.' : 'O token foi recusado pela Meta.' ?></strong>
  <?= h($alerta['msg']) ?> (desde <?= h(data_br($alerta['em'])) ?>).
  <span class="d-block small mt-1">Depois de trocar o token em app/config.php, este aviso some na próxima execução do cron (até 5 minutos).</span></div>
<?php endif; ?>
<?php if ($recusados): ?>
<div class="alert alert-warning" role="alert">
  <strong>A Meta recusou eventos.</strong> Confira o nome:
  <?php foreach ($recusados as $i => $r): ?><?= $i ? '; ' : '' ?><?= h(Conversoes::EVENTOS[$r['chave']]['rotulo'] ?? (string) $r['chave']) ?> enviado como "<?= h((string) $r['evento']) ?>" (<?= (int) $r['n'] ?>)<?php endforeach; ?>.
  Troque o nome abaixo e use "Reenviar" na tela <a class="link-alvo" href="<?= h(url('/conversoes?status=falhou')) ?>">Conversões</a>.
</div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-12 col-xl-8">
    <form method="post" action="<?= h(url('/configuracoes/conversoes/salvar')) ?>" class="card mb-3">
      <?= Csrf::campo() ?>
      <div class="card-body">
        <h2 class="h6">Eventos enviados à Meta (API de Conversões, WhatsApp)</h2>
        <p class="small text-body-secondary">Só leads que vieram de anúncio de clique para o WhatsApp (com <code>ctwa_clid</code>) são enviados, uma única vez por evento,
          pelo cron a cada 5 minutos. Nenhum dado pessoal vai junto: só o identificador do clique e o ID da conta do WhatsApp Business.
          Os nomes são os aceitos pela Meta para mensagens (Business Messaging); só troque se a Meta recusar um nome.</p>
        <?php foreach (Conversoes::EVENTOS as $k => $e): ?>
        <fieldset class="border-top pt-3 mt-3">
          <legend class="h6 mb-1 fs-6"><?= h($e['rotulo']) ?></legend>
          <p class="small text-body-secondary mb-2"><?= h($e['gatilho']) ?></p>
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="cv_ativo_<?= h($k) ?>" name="ativo_<?= h($k) ?>" value="1"<?= $mapa[$k]['ativo'] ? ' checked' : '' ?>>
                <label class="form-check-label" for="cv_ativo_<?= h($k) ?>">Enviar este evento</label>
              </div>
            </div>
            <div class="col-12 col-md-7">
              <label class="form-label" for="cv_nome_<?= h($k) ?>">Nome do evento na Meta</label>
              <input class="form-control" id="cv_nome_<?= h($k) ?>" name="nome_<?= h($k) ?>" maxlength="50" required autocomplete="off" spellcheck="false"
                     pattern="[A-Za-z][A-Za-z0-9_]{1,49}" value="<?= h($mapa[$k]['nome']) ?>" aria-describedby="cv_padrao_<?= h($k) ?>">
              <div class="form-text" id="cv_padrao_<?= h($k) ?>">Padrão: <code><?= h($e['nome']) ?></code></div>
            </div>
          </div>
        </fieldset>
        <?php endforeach; ?>
        <div class="row g-3 border-top pt-3 mt-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="cv_versao">Versão da Graph API</label>
            <input class="form-control" id="cv_versao" name="versao" maxlength="10" required value="<?= h($versao) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="cv_prazo">Prazo máximo do evento (dias)</label>
            <input type="number" class="form-control" id="cv_prazo" name="prazo_dias" min="1" max="<?= (int) Conversoes::PRAZO_PADRAO_DIAS ?>" required value="<?= (int) $prazoDias ?>" aria-describedby="cv_prazo_ajuda">
            <div class="form-text" id="cv_prazo_ajuda">A Meta recusa eventos com mais de 7 dias. Mais antigos ficam como "expirado" e não são enviados.</div>
          </div>
        </div>
      </div>
      <div class="card-footer bg-transparent">
        <button class="btn btn-primary" type="submit">Salvar conversões</button>
      </div>
    </form>
  </div>
  <div class="col-12 col-xl-4">
    <section class="card mb-3" aria-labelledby="tituloCvAcesso">
      <div class="card-body">
        <h2 class="h6" id="tituloCvAcesso">Acesso à Meta</h2>
        <p class="small text-body-secondary">O ID do dataset e o token <strong>não</strong> ficam aqui: são digitados só no arquivo <code>app/config.php</code>
          (chaves <code>conversoes.dataset_id</code> e <code>conversoes.token</code>). O token precisa das permissões
          <code>whatsapp_business_management</code> e <code>whatsapp_business_manage_events</code>.</p>
        <ul class="list-unstyled small mb-0">
          <li class="mb-1">ID do dataset: <?= $datasetInvalido ? '<span class="badge text-bg-danger">inválido (só números)</span>' : $selo($datasetOk) ?></li>
          <li class="mb-1">Token: <?= $selo($tokenOk) ?></li>
          <li class="mb-1">ID da conta do WhatsApp Business: <?= $selo($wabaOk) ?> <a class="link-alvo" href="<?= h(url('/configuracoes?aba=whatsapp')) ?>">WhatsApp</a></li>
          <?php if ($emTeste): ?><li><span class="badge text-bg-info">simulador local</span></li><?php endif; ?>
        </ul>
        <?php if ($erroConfig): ?><p class="small text-danger mt-2 mb-0"><?= h($erroConfig) ?> Enquanto isso, os eventos esperam na fila sem gastar tentativas.</p><?php endif; ?>
      </div>
    </section>
    <section class="card mb-3">
      <div class="card-body">
        <h2 class="h6">Acompanhar os envios</h2>
        <p class="small mb-0">Fila, respostas da Meta, código de teste e "Reenviar" ficam na tela <a class="link-alvo" href="<?= h(url('/conversoes')) ?>">Conversões</a>.</p>
      </div>
    </section>
  </div>
</div>

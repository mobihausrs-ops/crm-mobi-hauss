<?php
$selo = static fn(bool $ok, string $sim, string $nao): string => $ok
    ? '<span class="badge text-bg-success">' . h($sim) . '</span>'
    : '<span class="badge text-bg-warning">' . h($nao) . '</span>';
?>
<div class="row g-3">
  <div class="col-12 col-xl-7">
    <form method="post" action="<?= h(url('/configuracoes/whatsapp/salvar')) ?>" class="card mb-3">
      <?= Csrf::campo() ?>
      <div class="card-body">
        <h2 class="h6">Conexão com a Meta (WhatsApp Cloud API)</h2>
        <p class="small text-body-secondary">Os IDs ficam no painel da Meta (WhatsApp &gt; Configuração da API). O token de acesso e a chave secreta do app
          <strong>não</strong> ficam aqui: são digitados só no arquivo <code>app/config.php</code> (chaves <code>whatsapp.token</code> e <code>whatsapp.app_secret</code>).</p>
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="wa_phone">Phone number ID</label>
            <input class="form-control" id="wa_phone" name="phone_number_id" maxlength="25" inputmode="numeric" autocomplete="off" value="<?= h($wa['phone_number_id']) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="wa_waba">WABA ID (conta do WhatsApp Business)</label>
            <input class="form-control" id="wa_waba" name="waba_id" maxlength="25" inputmode="numeric" autocomplete="off" value="<?= h($wa['waba_id']) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="wa_app">App ID</label>
            <input class="form-control" id="wa_app" name="app_id" maxlength="25" inputmode="numeric" autocomplete="off" value="<?= h($wa['app_id']) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="wa_esconfig">ID da configuração do cadastro (Coexistência)</label>
            <input class="form-control" id="wa_esconfig" name="es_config_id" maxlength="25" inputmode="numeric" autocomplete="off" value="<?= h($wa['es_config_id']) ?>" aria-describedby="wa_esconfig_ajuda">
            <div class="form-text" id="wa_esconfig_ajuda">Painel da Meta &gt; Facebook Login for Business &gt; Configurações.</div>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="wa_versao">Versão da Graph API</label>
            <input class="form-control" id="wa_versao" name="versao" maxlength="10" required value="<?= h($wa['versao']) ?>">
          </div>
        </div>

        <h2 class="h6 mt-4">Custos e mensagens</h2>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" role="switch" id="wa_templates" name="templates" value="1"<?= $wa['templates'] ? ' checked' : '' ?>>
          <label class="form-check-label fw-semibold" for="wa_templates">Permitir modelos (templates) pelo CRM</label>
        </div>
        <p class="small text-body-secondary">Desligado, o CRM só responde dentro da janela de 24 h. Ligado, aparece a lista dos modelos aprovados, sempre com confirmação de custo.</p>
        <div class="row g-3">
          <div class="col-12 col-md-4">
            <label class="form-label" for="wa_cota">Mensagens de serviço grátis por mês</label>
            <input type="number" class="form-control" id="wa_cota" name="cota" min="0" max="1000000" required value="<?= (int) $wa['cota'] ?>">
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="wa_ret">Apagar mídias de perdidos há (dias)</label>
            <input type="number" class="form-control" id="wa_ret" name="retencao" min="0" max="3650" required value="<?= (int) $wa['retencao'] ?>">
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label" for="wa_espaco">Avisar quando as mídias passarem de (MB)</label>
            <input type="number" class="form-control" id="wa_espaco" name="alerta_mb" min="0" max="1000000" required value="<?= (int) $wa['alerta_mb'] ?>">
          </div>
        </div>
        <p class="small text-body-secondary mt-2 mb-0">Uso neste mês: <?= (int) $usoCota ?> de <?= (int) $wa['cota'] ?> mensagens de serviço (enviadas pelo CRM ou já cobradas pela Meta).
          Retenção 0 = nunca apagar. Mídias guardadas hoje: <?= h(number_format((float) $espacoMb, 1, ',', '.')) ?> MB.</p>
      </div>
      <div class="card-footer bg-transparent">
        <button class="btn btn-primary" type="submit">Salvar WhatsApp</button>
      </div>
    </form>

    <section class="card mb-3" id="coexistencia" aria-labelledby="tituloCoexistencia">
      <div class="card-body">
        <h2 class="h6" id="tituloCoexistencia">Conectar o número do WhatsApp Business (Coexistência)</h2>
        <p class="small text-body-secondary">O número continua no app WhatsApp Business do celular e as conversas passam a entrar também no CRM.
          Abre a janela da Meta: entre com a conta que administra a empresa, escolha a opção de conectar o número que já usa o app WhatsApp Business, digite o número e siga as instruções que chegam no celular
          (tocar em <em>Conectar</em> e permitir o compartilhamento do histórico).</p>
        <?php $esPronto = $wa['app_id'] !== '' && $wa['es_config_id'] !== '' && $secretOk; ?>
        <?php if (!$esPronto): ?>
        <p class="small mb-2"><span class="badge text-bg-warning">Falta preencher</span>
          <?= h(implode(' · ', array_filter([$wa['app_id'] === '' ? 'App ID' : '', $wa['es_config_id'] === '' ? 'ID da configuração do cadastro' : '', !$secretOk ? 'chave secreta do app (app/config.php)' : '']))) ?></p>
        <?php endif; ?>
        <button class="btn btn-success" type="button" id="btnCoexistencia"
          data-app-id="<?= h($wa['app_id']) ?>" data-config-id="<?= h($wa['es_config_id']) ?>" data-versao="<?= h($wa['versao']) ?>"
          data-url="<?= h(url('/configuracoes/whatsapp/coexistencia')) ?>"<?= $esPronto ? '' : ' disabled' ?>>
          <i class="bi bi-whatsapp" aria-hidden="true"></i> Conectar número do WhatsApp Business
        </button>
        <div class="small mt-3" id="coexistenciaSituacao" role="status" aria-live="polite"></div>
        <?php if ($coexistencia): ?>
        <div class="alert <?= $coexistencia['ok'] ? 'alert-success' : 'alert-warning' ?> small mt-3 mb-0">
          <strong>Última conexão (<?= h(data_br((string) ($coexistencia['em'] ?? ''))) ?>):</strong> <?= h((string) ($coexistencia['mensagem'] ?? '')) ?>
          <?php if (!empty($coexistencia['passos']) && is_array($coexistencia['passos'])): ?>
          <ul class="mb-0 mt-1">
            <?php $rotPasso = ['token' => 'Autorização da Meta', 'ids' => 'IDs gravados no CRM', 'webhook' => 'Avisos da conta para o CRM',
                'contatos' => 'Contatos do celular', 'historico' => 'Histórico do celular', 'conferencia' => 'Conferência do número']; ?>
            <?php foreach ($coexistencia['passos'] as $passo => $res): ?>
            <li><?= h($rotPasso[$passo] ?? (string) $passo) ?>: <?= h(mb_strimwidth((string) $res, 0, 220, '…')) ?></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <p class="mb-0 mt-2">Depois de conectar: no Gerenciador de Negócios, em Usuários do sistema, dê ao usuário do sistema do CRM acesso total à conta do WhatsApp nova e clique em <em>Testar conexão</em>. Se o teste falhar por falta de permissão, é esse acesso que falta.</p>
        </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="card mb-3" id="respostas" aria-labelledby="tituloRespostas">
      <div class="card-body">
        <h2 class="h6" id="tituloRespostas">Respostas rápidas</h2>
        <p class="small text-body-secondary">Na conversa, digite <strong>/</strong> e o atalho para inserir o texto.</p>
        <?php if (!$respostas): ?>
        <p class="small text-body-secondary">Nenhuma resposta cadastrada.</p>
        <?php endif; ?>
        <?php foreach ($respostas as $r): $rid = (int) $r['id']; ?>
        <details class="border rounded p-2 mb-2">
          <summary class="link-alvo">/<?= h($r['atalho']) ?><?= (int) $r['ativo'] ? '' : ' (inativa)' ?></summary>
          <form method="post" action="<?= h(url('/configuracoes/whatsapp/respostas/salvar')) ?>" class="mt-2">
            <?= Csrf::campo() ?>
            <input type="hidden" name="id" value="<?= $rid ?>">
            <label class="form-label" for="rr_at<?= $rid ?>">Atalho</label>
            <input class="form-control mb-2" id="rr_at<?= $rid ?>" name="atalho" maxlength="40" required value="<?= h($r['atalho']) ?>">
            <label class="form-label" for="rr_tx<?= $rid ?>">Texto</label>
            <textarea class="form-control mb-2" id="rr_tx<?= $rid ?>" name="texto" rows="3" maxlength="4096" required><?= h($r['texto']) ?></textarea>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch" id="rr_on<?= $rid ?>" name="ativo" value="1"<?= (int) $r['ativo'] ? ' checked' : '' ?>>
              <label class="form-check-label" for="rr_on<?= $rid ?>">Ativa</label>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <button class="btn btn-primary" type="submit">Salvar</button>
              <button class="btn btn-outline-danger" type="submit" formaction="<?= h(url('/configuracoes/whatsapp/respostas/' . $rid . '/apagar')) ?>" data-confirmar="Apagar a resposta /<?= h($r['atalho']) ?>?">Apagar</button>
            </div>
          </form>
        </details>
        <?php endforeach; ?>
        <form method="post" action="<?= h(url('/configuracoes/whatsapp/respostas/salvar')) ?>" class="border-top pt-3 mt-3">
          <?= Csrf::campo() ?>
          <div class="row g-2">
            <div class="col-12 col-md-4">
              <label class="form-label" for="rr_novo_at">Novo atalho</label>
              <input class="form-control" id="rr_novo_at" name="atalho" maxlength="40" required placeholder="ex.: horario">
            </div>
            <div class="col-12 col-md-8">
              <label class="form-label" for="rr_novo_tx">Texto</label>
              <textarea class="form-control" id="rr_novo_tx" name="texto" rows="2" maxlength="4096" required></textarea>
            </div>
          </div>
          <button class="btn btn-outline-primary mt-2" type="submit">Adicionar resposta</button>
        </form>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <div class="card mb-3"><div class="card-body">
      <h2 class="h6">Situação</h2>
      <ul class="list-unstyled small mb-3">
        <li class="mb-1">Token de acesso (app/config.php): <?= $selo($tokenOk, 'preenchido', 'vazio') ?></li>
        <li class="mb-1">Chave secreta do app (app/config.php): <?= $selo($secretOk, 'preenchida', 'vazia: o webhook recusa tudo') ?></li>
        <?php if (!empty($erroGraphBase)): ?><li class="mb-1"><span class="badge text-bg-danger">Endereço da Graph API recusado</span> <?= h($erroGraphBase) ?></li><?php endif; ?>
        <?php if ($graphTeste): ?><li class="mb-1"><span class="badge text-bg-info">Modo de teste: Graph API apontando para outro servidor</span></li><?php endif; ?>
        <li class="mb-1">Fila do webhook: <?= (int) $fila['pendentes'] ?> pendente(s), <?= (int) $fila['erros'] ?> com erro.</li>
        <?php if ($fila['ultimo_erro']): ?>
        <li class="mb-1 text-break">Último erro (<?= h(data_br((string) $fila['ultimo_erro']['processado_em'])) ?>): <?= h(mb_strimwidth((string) $fila['ultimo_erro']['erro'], 0, 220, '…')) ?></li>
        <?php endif; ?>
        <li class="mb-1">Último aviso recebido da Meta: <?= $fila['ultimo'] ? h(data_br($fila['ultimo'])) : 'nenhum' ?></li>
        <?php if ($historico): ?>
        <li class="mb-1">Importação do histórico: fase <?= h((string) ($historico['fase'] ?? '')) ?>, progresso <?= h((string) ($historico['progresso'] ?? '')) ?>% (<?= h(data_br((string) ($historico['em'] ?? ''))) ?>)</li>
        <?php endif; ?>
        <?php if ($historicoSoContatos): ?>
        <li class="mb-1">Histórico do celular: só de quem já é contato do CRM<?= $historicoIgnoradas ? ' (' . (int) $historicoIgnoradas . ' conversa(s) de outros números ignorada(s))' : '' ?>.</li>
        <?php endif; ?>
      </ul>
      <?php if ((int) $fila['erros'] > 0): ?>
      <form method="post" action="<?= h(url('/configuracoes/whatsapp/reprocessar')) ?>" class="mb-3">
        <?= Csrf::campo() ?>
        <button class="btn btn-outline-danger" type="submit" data-confirmar="Devolver à fila os <?= (int) $fila['erros'] ?> aviso(s) com erro? O que já entrou no CRM não é duplicado."><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Reprocessar erros</button>
      </form>
      <?php endif; ?>
      <?php if ($ultimoStatus): ?>
      <div class="alert <?= $ultimoStatus['ok'] ? 'alert-success' : 'alert-warning' ?> small" role="status">
        <?php if ($ultimoStatus['ok']): ?>
        Conectado: <?= h($ultimoStatus['verified_name'] ?? '') ?> · <?= h($ultimoStatus['display_phone_number'] ?? '') ?><br>
        Qualidade: <?= h($ultimoStatus['quality_rating'] ?? '—') ?> · Verificação: <?= h($ultimoStatus['code_verification_status'] ?? '—') ?>
        <?php else: ?>
        Falhou: <?= h($ultimoStatus['erro'] ?? '') ?>
        <?php endif; ?>
        <br><span class="text-body-secondary">Testado em <?= h(data_br($ultimoStatus['em'] ?? '')) ?></span>
      </div>
      <?php endif; ?>
      <form method="post" action="<?= h(url('/configuracoes/whatsapp/status')) ?>">
        <?= Csrf::campo() ?>
        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-plug" aria-hidden="true"></i> Testar conexão</button>
      </form>
    </div></div>

    <div class="card mb-3"><div class="card-body">
      <h2 class="h6">Webhook (painel da Meta &gt; WhatsApp &gt; Configuração)</h2>
      <p class="small mb-1">URL de retorno:</p>
      <p class="small"><code class="texto-anotacao"><?= h($webhookUrl) ?></code></p>
      <p class="small mb-1">Verify token:</p>
      <p class="small"><?= $wa['verify_token'] !== '' ? '<code class="texto-anotacao">' . h($wa['verify_token']) . '</code>' : '<span class="text-body-secondary">ainda não gerado</span>' ?></p>
      <p class="small text-body-secondary">Assine os campos: messages, smb_message_echoes, history, smb_app_state_sync e account_update.</p>
      <form method="post" action="<?= h(url('/configuracoes/whatsapp/verify-token')) ?>">
        <?= Csrf::campo() ?>
        <button class="btn btn-outline-secondary" type="submit"<?= $wa['verify_token'] !== '' ? ' data-confirmar="Gerar outro verify token? O atual deixa de valer e precisa ser trocado no painel da Meta."' : '' ?>><?= $wa['verify_token'] !== '' ? 'Gerar novo verify token' : 'Gerar verify token' ?></button>
      </form>
    </div></div>

    <form method="post" action="<?= h(url('/configuracoes/whatsapp/testar-envio')) ?>" class="card mb-3">
      <?= Csrf::campo() ?>
      <div class="card-body">
        <h2 class="h6">Testar envio</h2>
        <p class="small text-body-secondary">Envia "Teste de envio do CRM Mobi Hauss." para o número. Só chega se esse número mandou mensagem para a loja nas últimas 24 h.</p>
        <label class="form-label" for="wa_teste_num">WhatsApp com DDD</label>
        <input class="form-control" id="wa_teste_num" name="numero" maxlength="30" inputmode="tel" data-mascara-whatsapp autocomplete="off" required>
      </div>
      <div class="card-footer bg-transparent">
        <button class="btn btn-outline-primary" type="submit" data-confirmar="Enviar a mensagem de teste para este número?">Enviar teste</button>
      </div>
    </form>
  </div>
</div>

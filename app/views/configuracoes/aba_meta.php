<?php
$statusConta = [1 => 'Ativa', 2 => 'Desativada', 3 => 'Pagamento pendente', 7 => 'Em análise de risco', 8 => 'Acerto pendente', 9 => 'Em período de carência', 100 => 'Encerramento pendente', 101 => 'Encerrada'];
$tipos = ['estrutura' => 'Estrutura', 'insights' => 'Insights', 'carga' => 'Carga inicial', 'atribuicao' => 'Atribuição', 'teste' => 'Teste do token'];
$dataLocal = static fn(?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '';
?>
<?php if ($alerta): ?>
<div class="alert alert-danger" role="alert">
  <strong><?= $alerta['tipo'] === 'permissao' ? 'O token perdeu a permissão.' : ($alerta['tipo'] === 'config' ? 'Configuração incompleta.' : 'O token da Meta expirou ou é inválido.') ?></strong>
  <?= h($alerta['msg']) ?> (desde <?= h(data_br($alerta['em'])) ?>). Enquanto isso, campanhas e investimento não são atualizados.
</div>
<?php endif; ?>
<?php if ($pausadoAte): ?>
<div class="alert alert-warning">Limite de uso da Meta atingido. O CRM volta a ler a partir de <?= h(data_br($pausadoAte)) ?>.</div>
<?php endif; ?>
<?php if ($erroGraphBase): ?>
<div class="alert alert-danger" role="alert"><strong>Endereço da Meta recusado.</strong> <?= h($erroGraphBase) ?></div>
<?php endif; ?>
<?php View::partial('meta_dias_sem_insights', ['faltam' => $diasSemInsights]); ?>
<div class="row g-3">
  <div class="col-12 col-xl-7">
    <form method="post" action="<?= h(url('/configuracoes/meta/salvar')) ?>" class="card mb-3">
      <?= Csrf::campo() ?>
      <div class="card-body">
        <h2 class="h6">Conta de anúncios (Meta Marketing API, só leitura)</h2>
        <p class="small text-body-secondary">O token de acesso <strong>não</strong> fica aqui: é digitado só no arquivo <code>app/config.php</code> (chave <code>meta_ads.token</code>),
          um token de usuário do sistema com a permissão <code>ads_read</code> e acesso à conta.</p>
        <p class="mb-3">Token: <?= $tokenOk ? '<span class="badge text-bg-success">preenchido</span>' : '<span class="badge text-bg-warning">não preenchido</span>' ?>
          <?php if ($emTeste): ?><span class="badge text-bg-info">simulador local</span><?php endif; ?></p>
        <div class="row g-3">
          <div class="col-12 col-md-6">
            <label class="form-label" for="ma_conta">ID da conta de anúncios</label>
            <input class="form-control" id="ma_conta" name="conta" maxlength="40" required autocomplete="off" value="<?= h($meta['conta']) ?>">
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label" for="ma_versao">Versão da Graph API</label>
            <input class="form-control" id="ma_versao" name="versao" maxlength="10" required value="<?= h($meta['versao']) ?>">
          </div>
          <div class="col-12">
            <label class="form-label" for="ma_acao">Ação contada como conversa iniciada (action_type)</label>
            <input class="form-control" id="ma_acao" name="acao" maxlength="100" required value="<?= h($meta['acao']) ?>" aria-describedby="ma_acao_ajuda">
            <div class="form-text" id="ma_acao_ajuda">Padrão: <code><?= h(MetaAdsConfig::ACTION_CONVERSA_PADRAO) ?></code> ("Messaging Conversations Started"). Só mude se a Meta trocar o nome.</div>
          </div>
        </div>
      </div>
      <div class="card-footer bg-transparent">
        <button class="btn btn-primary" type="submit">Salvar anúncios</button>
      </div>
    </form>

    <section class="card mb-3" aria-labelledby="tituloCarga" id="carga">
      <div class="card-body">
        <h2 class="h6" id="tituloCarga">Carga inicial (histórico)</h2>
        <p class="small text-body-secondary">Importa o investimento diário em lotes de <?= (int) MetaSync::LOTE_DIAS ?> dias. Com a página aberta, os lotes seguem um atrás do outro; se fechar, o cron continua um lote a cada 5 minutos.</p>
        <div data-carga-estado<?= $carga ? ' data-status="' . h($carga['status']) . '"' : '' ?>>
          <?php if ($carga): ?>
          <p class="mb-1" data-carga-texto>
            <?= h(['andamento' => 'Em andamento', 'concluida' => 'Concluída', 'erro' => 'Parada por erro', 'cancelada' => 'Cancelada'][$carga['status']] ?? $carga['status']) ?>:
            <?= h($dataLocal($carga['de'])) ?> a <?= h($dataLocal($carga['ate'])) ?> — <?= (int) $carga['dias_feitos'] ?> de <?= (int) $carga['dias_total'] ?> dias (<?= (int) $carga['pct'] ?>%).
            <?php if ($carga['erro']): ?><span class="text-danger">Último erro: <?= h($carga['erro']) ?></span><?php endif; ?>
          </p>
          <?php else: ?>
          <p class="mb-1" data-carga-texto>Nenhuma carga feita.</p>
          <?php endif; ?>
          <div class="progress mb-2" role="progressbar" aria-label="Progresso da carga" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) ($carga['pct'] ?? 0) ?>" data-carga-barra-externa>
            <div class="progress-bar" data-carga-barra data-pct="<?= (int) ($carga['pct'] ?? 0) ?>"></div>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-end">
          <form method="post" action="<?= h(url('/campanhas/carga/iniciar')) ?>" class="d-flex flex-wrap gap-2 align-items-end" data-carga-iniciar data-lote-url="<?= h(url('/campanhas/carga/lote')) ?>">
            <?= Csrf::campo() ?>
            <input type="hidden" name="voltar" value="/configuracoes?aba=meta#carga">
            <div>
              <label class="form-label" for="ma_dias">Dias para trás</label>
              <input type="number" class="form-control" id="ma_dias" name="dias" min="1" max="365" value="90" required>
            </div>
            <button class="btn btn-primary" type="submit"<?= $tokenOk ? '' : ' disabled' ?>>Importar período</button>
          </form>
          <?php if ($carga && $carga['status'] === 'andamento'): ?>
          <button class="btn btn-outline-primary" type="button" data-carga-continuar data-lote-url="<?= h(url('/campanhas/carga/lote')) ?>">Continuar agora</button>
          <form method="post" action="<?= h(url('/campanhas/carga/cancelar')) ?>">
            <?= Csrf::campo() ?>
            <input type="hidden" name="voltar" value="/configuracoes?aba=meta#carga">
            <button class="btn btn-outline-secondary" type="submit">Cancelar carga</button>
          </form>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tituloExec">
      <div class="card-body">
        <h2 class="h6" id="tituloExec">Últimas sincronizações</h2>
        <?php if (!$execucoes): ?><p class="small text-body-secondary mb-0">Nenhuma ainda.</p><?php endif; ?>
        <ul class="list-unstyled mb-0 small">
          <?php foreach ($execucoes as $e): ?>
          <li class="border-bottom py-2">
            <span class="badge <?= (int) $e['ok'] ? 'text-bg-success' : 'text-bg-danger' ?>"><?= (int) $e['ok'] ? 'ok' : 'erro' ?></span>
            <strong><?= h($tipos[$e['tipo']] ?? $e['tipo']) ?></strong> (<?= $e['origem'] === 'cron' ? 'automático' : 'botão' ?>) — <?= h(data_br($e['iniciado_em'])) ?>
            <?php if ($e['periodo_de']): ?>· <?= h($dataLocal($e['periodo_de'])) ?> a <?= h($dataLocal($e['periodo_ate'])) ?><?php endif; ?>
            <span class="d-block text-body-secondary"><?= h((int) $e['ok'] ? (string) $e['resumo'] : (string) $e['erro']) ?></span>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <section class="card mb-3" aria-labelledby="tituloToken">
      <div class="card-body">
        <h2 class="h6" id="tituloToken">Status do token</h2>
        <?php if ($statusToken): ?>
          <?php if (!empty($statusToken['ok'])): ?>
          <p class="mb-1"><span class="badge text-bg-success">funcionando</span> testado em <?= h(data_br($statusToken['em'])) ?></p>
          <p class="small mb-1">Conta: <?= h($statusToken['nome'] ?? '') ?> · <?= h($statusConta[(int) ($statusToken['status'] ?? 0)] ?? 'status ' . (int) ($statusToken['status'] ?? 0)) ?> · moeda <?= h($statusToken['moeda'] ?? '') ?></p>
          <p class="small mb-0">Fuso da conta: <?= h($statusToken['fuso'] ?? '') ?>
            <?php if (($statusToken['fuso'] ?? '') !== '' && $statusToken['fuso'] !== $fusoLoja): ?>
            <span class="text-danger d-block">Diferente do fuso da loja (<?= h($fusoLoja) ?>): as datas dos insights e dos leads não vão bater.</span>
            <?php endif; ?></p>
          <?php else: ?>
          <p class="mb-0"><span class="badge text-bg-danger">recusado</span> em <?= h(data_br($statusToken['em'])) ?>: <?= h($statusToken['erro'] ?? '') ?></p>
          <?php endif; ?>
        <?php else: ?>
        <p class="small text-body-secondary">Ainda não testado.</p>
        <?php endif; ?>
        <form method="post" action="<?= h(url('/configuracoes/meta/testar')) ?>" class="mt-2">
          <?= Csrf::campo() ?>
          <button class="btn btn-outline-primary" type="submit"<?= $tokenOk ? '' : ' disabled' ?>>Testar token</button>
        </form>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tituloSync">
      <div class="card-body">
        <h2 class="h6" id="tituloSync">Sincronização automática</h2>
        <ul class="small mb-2 ps-3">
          <li>Estrutura (campanhas, conjuntos e anúncios): a cada 6 h. Última com sucesso: <?= $estruturaOk ? h(data_br($estruturaOk)) : 'nunca' ?>.</li>
          <li>Insights diários: a partir das 6h (<?= h($fusoLoja) ?>), relendo os últimos 3 dias e hoje; se uma falha durou mais, volta até 3 dias antes do último dia lido (no máximo <?= (int) MetaSync::JANELA_MAX_DIAS ?> dias), em lotes de <?= (int) MetaSync::LOTE_DIAS ?> dias. Último dia processado: <?= $insightsDia ? h($dataLocal($insightsDia)) : 'nunca' ?><?= $insightsOkAte ? '; dados lidos até ' . h($dataLocal($insightsOkAte)) : '' ?>.</li>
          <li>Ontem e hoje são relidos às <?= h(implode('h, ', MetaSync::HORAS_RELEITURA)) ?>h<?= $releitura ? ' (última releitura: ' . h($dataLocal(substr($releitura, 0, 10)) . ', ' . substr($releitura, 11) . 'h') . ')' : '' ?>.</li>
          <li>Leads com anúncio recebem conjunto e campanha a cada execução do cron (5 min).</li>
          <li>Cada execução automática tem até <?= (int) MetaSync::PRAZO_CRON ?> s e o botão até <?= (int) MetaSync::PRAZO_BOTAO ?> s; o que não couber segue na próxima. A Meta roda separada do WhatsApp: as mensagens nunca esperam por ela.</li>
          <li>Falhou? Nova tentativa em 30 min; limite de uso da Meta pausa as leituras pelo tempo indicado pela Meta (mínimo 15 min), sem repetir a chamada.</li>
          <li>Cron do servidor: <?= $cronUltimo ? 'última execução ' . h(data_br($cronUltimo)) : '<span class="text-danger">ainda não rodou</span>' ?>.</li>
        </ul>
        <form method="post" action="<?= h(url('/campanhas/sincronizar')) ?>" data-sincronizar>
          <?= Csrf::campo() ?>
          <input type="hidden" name="voltar" value="/configuracoes?aba=meta">
          <button class="btn btn-outline-primary" type="submit"<?= $tokenOk ? '' : ' disabled' ?>><i class="bi bi-arrow-repeat" aria-hidden="true"></i><span data-rotulo>Sincronizar agora</span></button>
        </form>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tituloErros">
      <div class="card-body">
        <h2 class="h6" id="tituloErros">Erros e uso da Meta</h2>
        <p class="small mb-1">Último erro: <?= $ultimoErro ? h(data_br($ultimoErro['em']) . ' — ' . $ultimoErro['msg']) : 'nenhum' ?></p>
        <p class="small mb-1">Uso informado pela Meta: <?= $uso ? (int) $uso['pct'] . '%' . ($uso['tipo'] !== '' ? ' (' . h($uso['tipo']) . ')' : '') . ' em ' . h(data_br($uso['em'])) : 'sem leitura' ?>.</p>
        <?php if ($conferencia): ?>
        <p class="small mb-0">Conferência do último lote (<?= h($dataLocal($conferencia['de'])) ?> a <?= h($dataLocal($conferencia['ate'])) ?>):
          soma dos anúncios <?= h(moeda($conferencia['anuncios_cent'] / 100)) ?><?php if ($conferencia['conta_cent'] !== null): ?>, total da conta <?= h(moeda($conferencia['conta_cent'] / 100)) ?>
          <?= (int) $conferencia['diferenca_cent'] === 0 ? '<span class="badge text-bg-success">confere</span>' : '<span class="badge text-bg-warning">diferença de ' . h(moeda($conferencia['diferenca_cent'] / 100)) . '</span>' ?>
          <?php else: ?> (total da conta indisponível)<?php endif; ?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

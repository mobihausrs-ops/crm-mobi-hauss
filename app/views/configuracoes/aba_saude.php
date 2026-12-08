<?php
// Configurações > Saúde do sistema (Etapa 8, só gestor). Só leitura; nenhum token aparece aqui.
$s = $saude;
$selo = static function (string $estado, string $rotulo): string {
    $cls = ['ok' => 'text-bg-success', 'alerta' => 'text-bg-warning', 'erro' => 'text-bg-danger'][$estado] ?? 'text-bg-secondary';
    $ico = ['ok' => 'bi-check-circle', 'alerta' => 'bi-exclamation-triangle', 'erro' => 'bi-x-octagon'][$estado] ?? 'bi-dash-circle';
    return '<span class="badge ' . $cls . '"><i class="bi ' . $ico . ' me-1" aria-hidden="true"></i>' . h($rotulo) . '</span>';
};
$quando = static function (?string $utc, string $vazio = 'nunca'): string {
    return $utc ? h(data_br($utc)) . ' <span class="text-body-secondary">(' . h(Tempo::ha($utc)) . ')</span>' : h($vazio);
};
$bytes = static fn($b): string => h(SaudeSistema::bytes((int) $b));
?>
<p class="text-body-secondary small mb-3">Horários no <?= h($s['fusoRotulo']) ?>. Página atualizada em <?= h(data_br($s['geradoEm'], 'd/m/Y H:i:s')) ?>.
  Esta página só lê o que o sistema já registrou: nenhum teste é feito ao abrir.</p>

<?php if ($s['problemas']): ?>
<div class="alert <?= in_array('erro', array_column($s['problemas'], 'estado'), true) ? 'alert-danger' : 'alert-warning' ?>" role="alert">
  <strong><?= count($s['problemas']) === 1 ? '1 ponto precisa de atenção' : count($s['problemas']) . ' pontos precisam de atenção' ?>:</strong>
  <?= h(implode('; ', array_column($s['problemas'], 'nome'))) ?>.
</div>
<?php else: ?>
<div class="alert alert-success" role="status"><strong>Tudo em dia.</strong> Rotinas rodando, sem falhas registradas.</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-xl-7">
    <section class="card mb-3" aria-labelledby="tituloRotinas">
      <div class="card-body pb-0">
        <h2 class="h6 mb-1" id="tituloRotinas">Rotinas automáticas</h2>
        <p class="small text-body-secondary mb-2">Quando o sistema avisa: cron parado se passar de <?= (int) SaudeSistema::CRON_MAX_MIN ?> min sem rodar; limpeza atrasada se passar de <?= (int) SaudeSistema::LIMPEZA_MAX_HORAS ?> h; backup atrasado se passar de <?= (int) SaudeSistema::BACKUP_MAX_HORAS ?> h sem backup completo.</p>
      </div>
      <ul class="list-group list-group-flush">
        <?php foreach ($s['rotinas'] as $r): ?>
        <li class="list-group-item">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <span class="fw-semibold"><?= h($r['nome']) ?></span>
            <?= $selo($r['estado'], $r['rotulo']) ?>
          </div>
          <div class="small"><?= h($r['emRotulo'] ?? 'Última execução') ?>: <?= $quando($r['em']) ?></div>
          <div class="small text-body-secondary"><?= h($r['detalhe']) ?></div>
          <?php if (!empty($r['acao'])): ?>
          <div class="small mt-1 <?= $r['estado'] === 'erro' ? 'text-danger' : '' ?>"><i class="bi bi-arrow-right-short" aria-hidden="true"></i><?= h($r['acao']) ?>
            <?php if (!empty($r['link'])): ?><a class="link-alvo ms-1" href="<?= h(url($r['link'])) ?>">Abrir</a><?php endif; ?></div>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="card mb-3" aria-labelledby="tituloAgenda">
      <div class="card-body pb-0">
        <h2 class="h6 mb-1" id="tituloAgenda">Agenda das rotinas (horário de Brasília)</h2>
        <p class="small text-body-secondary mb-2">Na Hostinger existe um único cron, a cada 5 min. O próprio CRM decide o que roda, sempre no horário de Brasília (America/Sao_Paulo), e cada rotina diária roda uma vez por dia.</p>
      </div>
      <ul class="list-group list-group-flush">
        <?php foreach ($s['agenda'] as $a): ?>
        <li class="list-group-item">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <span class="fw-semibold"><?= h($a['nome']) ?></span>
            <span class="small text-body-secondary"><?= h($a['quando']) ?></span>
          </div>
          <div class="small">Última execução: <?= $quando($a['ultima']) ?></div>
        </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="card mb-3" aria-labelledby="tituloTokens">
      <div class="card-body pb-0">
        <h2 class="h6 mb-1" id="tituloTokens">Tokens e acessos à Meta</h2>
        <p class="small text-body-secondary mb-2">Os tokens ficam só no <code>app/config.php</code> e nunca aparecem aqui. A data de expiração não é consultada pelo sistema:
          o que aparece é o resultado do último teste ou da última chamada à Meta.</p>
      </div>
      <ul class="list-group list-group-flush">
        <?php foreach ($s['tokens'] as $t): ?>
        <li class="list-group-item">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <span class="fw-semibold"><?= h($t['nome']) ?></span>
            <?= $selo($t['estado'], $t['rotulo']) ?>
          </div>
          <div class="small">Preenchido no app/config.php: <?= $t['preenchido'] ? 'sim' : '<strong>não</strong>' ?></div>
          <div class="small">Verificado em: <?= $quando($t['testadoEm'], 'não verificado') ?></div>
          <div class="small text-body-secondary">Validade (expiração): não verificada pelo sistema.</div>
          <div class="small text-body-secondary">Como testar: <?= h($t['testar']) ?>.
            <a class="link-alvo ms-1" href="<?= h(url($t['link'])) ?>">Abrir</a></div>
        </li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <?php $w = $s['webhook']; ?>
    <section class="card mb-3" aria-labelledby="tituloWebhook">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
          <h2 class="h6 mb-0" id="tituloWebhook">Webhook do WhatsApp</h2>
          <?= $selo($w['estado'], $w['rotulo']) ?>
        </div>
        <ul class="list-unstyled small mb-0">
          <li>Último aviso recebido: <?= $quando($w['ultimo'], 'nenhum nos últimos ' . Manutencao::DIAS_WEBHOOK . ' dias') ?></li>
          <li>Na fila para processar: <?= (int) $w['pendentes'] ?></li>
          <li>Com erro (esgotaram as tentativas): <?= (int) $w['erros'] ?>
            <?php if ($w['erros'] > 0): ?><a class="link-alvo ms-1" href="<?= h(url('/configuracoes?aba=whatsapp')) ?>">Reprocessar em WhatsApp</a><?php endif; ?></li>
        </ul>
      </div>
    </section>

    <?php $c = $s['conversoes']; ?>
    <section class="card mb-3" aria-labelledby="tituloConversoes">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
          <h2 class="h6 mb-0" id="tituloConversoes">Eventos de conversão</h2>
          <?= $selo($c['estado'], $c['rotulo']) ?>
        </div>
        <ul class="list-unstyled small mb-0">
          <li>Com falha (não serão reenviados sozinhos): <?= (int) $c['falhou'] ?>
            <?php if ($c['falhou'] > 0): ?><a class="link-alvo ms-1" href="<?= h(url('/conversoes?status=falhou')) ?>">Ver e reenviar</a><?php endif; ?></li>
          <li>Na fila (pendentes ou enviando): <?= (int) $c['pendentes'] ?></li>
        </ul>
      </div>
    </section>

    <?php $e = $s['espaco']; ?>
    <section class="card mb-3" aria-labelledby="tituloEspaco">
      <div class="card-body">
        <h2 class="h6 mb-2" id="tituloEspaco">Espaço usado</h2>
        <ul class="list-unstyled small mb-2">
          <li class="d-flex justify-content-between gap-2 border-bottom py-1"><span>Banco de dados (<?= (int) $e['tabelas'] ?> tabelas)</span><span class="fw-semibold text-nowrap"><?= $bytes($e['banco']) ?></span></li>
          <?php foreach ($e['pastas'] as $p): ?>
          <li class="d-flex justify-content-between gap-2 border-bottom py-1"><span><?= h($p['rotulo']) ?>, <?= (int) $p['arquivos'] ?> arquivo(s)<?= $p['incompleto'] ? ' (contagem parcial)' : '' ?></span>
            <span class="fw-semibold text-nowrap"><?= $bytes($p['bytes']) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($e['maiores']): ?>
        <p class="small text-body-secondary mb-1">Maiores tabelas:</p>
        <ul class="list-unstyled small mb-0">
          <?php foreach ($e['maiores'] as $m): ?>
          <li class="d-flex justify-content-between gap-2"><code class="text-break"><?= h((string) $m['tabela']) ?></code><span class="text-nowrap"><?= $bytes($m['bytes']) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <p class="small text-body-secondary mt-2 mb-0">O tamanho do banco vem do próprio MySQL (dados + índices, aproximado). O limite de disco é o do plano da Hostinger (hPanel).</p>
      </div>
    </section>

    <section class="card mb-3" aria-labelledby="tituloBackups">
      <div class="card-body">
        <h2 class="h6 mb-2" id="tituloBackups">Backups guardados (<?= count($e['backups']) ?>)</h2>
        <?php if (!$e['backups']): ?>
        <p class="small text-body-secondary mb-0">Nenhum backup ainda. O primeiro sai na próxima execução do backup.php (3h).</p>
        <?php else: ?>
        <ul class="list-unstyled small mb-2">
          <?php foreach (array_slice($e['backups'], 0, 28) as $b): ?>
          <li class="d-flex justify-content-between gap-2 border-bottom py-1"><span class="text-break"><?= h($b['nome']) ?></span><span class="text-nowrap"><?= $bytes($b['bytes']) ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <p class="small text-body-secondary mb-0">Ficam no servidor, fora da pasta pública, por <?= (int) Backup::DIAS_MANTER ?> dias. Para restaurar, veja as instruções no topo de
          <code>app/cron/restaurar.php</code>. Mantenha também os backups automáticos da Hostinger.</p>
      </div>
    </section>
  </div>
</div>

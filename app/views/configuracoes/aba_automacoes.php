<?php
$sw = static function (string $id, bool $ligado, string $rotulo): string {
    return '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="' . $id . '" name="' . $id . '" value="1"' . ($ligado ? ' checked' : '') . '>'
        . '<label class="form-check-label fw-semibold" for="' . $id . '">' . h($rotulo) . '</label></div>';
};
?>
<form method="post" action="<?= h(url('/configuracoes/automacoes/salvar')) ?>">
  <?= Csrf::campo() ?>
  <p class="text-body-secondary">As automações rodam pelo cron a cada 5 minutos e nunca criam a mesma tarefa duas vezes.
    <?= $ultimoCron ? 'Última execução do cron: ' . h(data_br($ultimoCron)) . '.' : '<strong>O cron ainda não rodou neste servidor.</strong>' ?></p>

  <div class="card mb-3"><div class="card-body">
    <?= $sw('atendimento_ativo', (bool) $cfg['atendimento']['ativo'], 'Alerta de lead sem atendimento') ?>
    <p class="small text-body-secondary mb-2">Lead novo sem resposta em <?= (int) $alertaMin ?> min de expediente gera alerta vermelho, som (se ligado no sino) e notificação. O tempo e o horário ficam em <a href="<?= h(url('/configuracoes?aba=horario')) ?>">Horário comercial</a>. Com conversa no WhatsApp, conta como resposta a mensagem enviada pelo CRM ou pelo celular da empresa; o alerta volta a cada nova mensagem do cliente sem resposta. Sem conversa, registrar uma anotação ou mover o lead de etapa conta como resposta.</p>
    <label class="form-label" for="atendimento_escalonar_min">Enviar e-mail ao gestor depois de (minutos de expediente)</label>
    <input type="number" class="form-control campo-margem" id="atendimento_escalonar_min" name="atendimento_escalonar_min" min="1" max="1440" required value="<?= h((string) $cfg['atendimento']['escalonar_min']) ?>">
  </div></div>

  <div class="card mb-3"><div class="card-body">
    <?= $sw('orcamento_ativo', (bool) $cfg['orcamento']['ativo'], 'Follow-ups depois do orçamento enviado') ?>
    <p class="small text-body-secondary mb-2">Cria tarefas de follow-up nos dias indicados depois do envio. Se a oportunidade for ganha ou perdida, as pendentes são canceladas.</p>
    <label class="form-label" for="orcamento_dias">Dias depois do envio (separados por vírgula)</label>
    <input class="form-control" id="orcamento_dias" name="orcamento_dias" maxlength="60" required inputmode="numeric" value="<?= h(implode(', ', (array) $cfg['orcamento']['dias'])) ?>">
  </div></div>

  <div class="row g-3 mb-3">
    <?php foreach ([
        ['proposta_vencendo', 'dias', 'Proposta vencendo', 'Cria a tarefa "Renovar ou fechar proposta" quando faltam este número de dias para a validade.', 'Dias antes da validade', 0, 60],
        ['parada', 'dias', 'Oportunidade parada', 'Avisa quando a oportunidade fica na mesma etapa por este número de dias. Cada etapa pode ter o próprio prazo (Funis e etapas).', 'Dias na mesma etapa (padrão)', 1, 365],
        ['prazo_imovel', 'dias', 'Prazo do imóvel', 'Cria a tarefa "Retomar contato" quando o prazo previsto (ex.: entrega das chaves) está a este número de dias.', 'Dias antes do prazo', 1, 365],
        ['recompra', 'dias', 'Recompra', 'Depois da venda fechada, cria a tarefa "Oferecer outro ambiente".', 'Dias depois da venda', 1, 1095],
    ] as [$regra, $campo, $titulo, $texto, $rotulo, $min, $max]): ?>
    <div class="col-12 col-lg-6">
      <div class="card h-100"><div class="card-body">
        <?= $sw($regra . '_ativo', (bool) $cfg[$regra]['ativo'], $titulo) ?>
        <p class="small text-body-secondary mb-2"><?= h($texto) ?></p>
        <label class="form-label" for="<?= $regra . '_' . $campo ?>"><?= h($rotulo) ?></label>
        <input type="number" class="form-control campo-margem" id="<?= $regra . '_' . $campo ?>" name="<?= $regra . '_' . $campo ?>" min="<?= $min ?>" max="<?= $max ?>" required value="<?= h((string) $cfg[$regra][$campo]) ?>">
      </div></div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="card mb-3"><div class="card-body">
    <?= $sw('resumo_diario_ativo', (bool) $cfg['resumo_diario']['ativo'], 'Resumo diário por e-mail') ?>
    <p class="small text-body-secondary mb-2">Vai para os gestores com as tarefas do dia, as atrasadas, os leads sem atendimento e as propostas sem retorno (proposta enviada sem contato registrado depois do envio).</p>
    <label class="form-label" for="resumo_diario_hora">Horário de envio</label>
    <input type="time" class="form-control campo-margem" id="resumo_diario_hora" name="resumo_diario_hora" required value="<?= h((string) $cfg['resumo_diario']['hora']) ?>">
  </div></div>

  <button class="btn btn-primary" type="submit">Salvar automações</button>
</form>

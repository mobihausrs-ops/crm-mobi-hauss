<?php
// Lote 3 (v1.3.0): Padrões de venda > financeiro, comissões e formulário do site. Dados de PadroesLote3::dados().
// $usuariosAtivos, $percentuais (centésimos), $diasAviso, $origens, $obrigado, $formAtivo, $codigo, $endpoint, $leadadsAtivo
$pct = static fn(int $c): string => rtrim(rtrim(str_replace('.', ',', Dinheiro::paraBanco($c)), '0'), ',');
?>
<input type="hidden" name="_lote3" value="1">
<h2 class="h5 mt-4">Financeiro e comissões</h2>
<div class="row g-3 mb-3">
  <div class="col-12 col-md-4">
    <label class="form-label" for="finDias">Avisar parcela quantos dias antes do vencimento</label>
    <input type="number" class="form-control" id="finDias" name="financeiro_dias_aviso" min="0" max="30" inputmode="numeric" value="<?= (int) $diasAviso ?>" aria-describedby="finDiasAjuda">
    <div class="form-text" id="finDiasAjuda">Cria uma tarefa para o vendedor do pedido (e outra quando atrasa). O CRM não cobra nem envia mensagem ao cliente.</div>
  </div>
  <div class="col-12 col-md-8">
    <fieldset>
      <legend class="form-label fs-6 mb-1">Comissão por vendedor (% sobre o valor recebido)</legend>
      <div class="row g-2">
        <?php foreach ($usuariosAtivos as $u): $id = (int) $u['id']; ?>
        <div class="col-12 col-sm-6">
          <div class="input-group">
            <label class="input-group-text text-truncate flex-grow-1" for="com<?= $id ?>"><?= h($u['nome']) ?></label>
            <input class="form-control text-end" id="com<?= $id ?>" name="comissao[<?= $id ?>]" inputmode="decimal" maxlength="6" value="<?= h($pct($percentuais[$id] ?? 0)) ?>">
            <span class="input-group-text">%</span>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="form-text">Padrão 0% (sem comissão). Vale para os recebimentos registrados depois de salvar; os já lançados mantêm o % do dia.</div>
    </fieldset>
  </div>
</div>

<h2 class="h5 mt-4" id="formularioSite">Formulário do site</h2>
<p class="text-body-secondary small">Cole o código abaixo numa página do site. Cada envio vira um lead com a origem "Site", vai para o vendedor padrão e registra o consentimento (LGPD: data, IP e versão do texto). O CRM não envia mensagem ao cliente. Proteções: só aceita envios dos endereços abaixo, campo isca contra robôs e no máximo 5 envios a cada 10 minutos por IP.</p>
<div class="form-check form-switch mb-3">
  <input class="form-check-input" type="checkbox" role="switch" id="siteAtivo" name="site_form_ativo" value="1"<?= $formAtivo ? ' checked' : '' ?>>
  <label class="form-check-label" for="siteAtivo">Receber leads do formulário do site</label>
</div>
<div class="row g-3 mb-3">
  <div class="col-12 col-md-6">
    <label class="form-label" for="siteOrigens">Endereços do site que podem enviar (um por linha)</label>
    <textarea class="form-control" id="siteOrigens" name="site_origens" rows="3" maxlength="2000" aria-describedby="siteOrigensAjuda"><?= h(implode("\n", $origens)) ?></textarea>
    <div class="form-text" id="siteOrigensAjuda">Só o começo do endereço, com https (ex.: https://www.mobihauss.com.br). Vazio = nenhum site pode enviar.</div>
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="siteObrigado">Página de obrigado (opcional)</label>
    <input class="form-control" id="siteObrigado" name="site_obrigado_url" maxlength="300" value="<?= h($obrigado) ?>" placeholder="https://www.mobihauss.com.br/obrigado" aria-describedby="siteObrigadoAjuda">
    <div class="form-text" id="siteObrigadoAjuda">Depois do envio, o visitante vai para esta página. Vazio = a mensagem de confirmação aparece no próprio formulário.</div>
  </div>
</div>
<div class="mb-3">
  <label class="form-label" for="codigoSite">Código para colar no site (envia para <?= h($endpoint) ?>)</label>
  <textarea class="form-control codigo-formulario" id="codigoSite" rows="8" readonly><?= h($codigo) ?></textarea>
  <button type="button" class="btn btn-outline-primary mt-2" data-copiar="#codigoSite"><i class="bi bi-clipboard" aria-hidden="true"></i> Copiar código</button>
  <div class="form-text">O envio dispara o evento <code>lead_form</code> no dataLayer (Google Tag Manager). Se o site bloquear scripts na página (política de segurança), o formulário ainda funciona sem JavaScript e mostra uma página de confirmação.</div>
</div>
<h2 class="h5 mt-4">Formulário da Meta (Lead Ads)</h2>
<p class="small mb-3">Situação: <strong><?= $leadadsAtivo ? 'ligado' : 'desligado' ?></strong>. Liga só pelo arquivo app/config.php (passo a passo em docs/passo-a-passo-lead-ads.md).</p>

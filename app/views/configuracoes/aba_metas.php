<?php
$e = $metaEditar;
$valorBr = static fn($v): string => $v === null ? '' : number_format((float) $v, 2, ',', '.');
?>
<div class="row g-3">
  <div class="col-12 col-xl-6">
    <form method="post" action="<?= h(url('/configuracoes/metas/salvar')) ?>" class="card h-100">
      <?= Csrf::campo() ?>
      <div class="card-body">
        <h2 class="h5">Meta de vendas do mês (loja)</h2>
        <p class="small text-body-secondary">Aparece no Início com a barra de progresso. Preencha a quantidade, o valor ou os dois. Salvar um mês que já tem meta substitui a anterior.</p>
        <div class="row g-3">
          <div class="col-12 col-sm-4">
            <label class="form-label" for="metaMes">Mês</label>
            <input type="month" class="form-control" id="metaMes" name="mes" required value="<?= h($e['mes']) ?>">
          </div>
          <div class="col-12 col-sm-4">
            <label class="form-label" for="metaQtd">Quantidade de vendas</label>
            <input class="form-control" id="metaQtd" name="meta_vendas_qtd" inputmode="numeric" maxlength="6" pattern="\d{1,6}" value="<?= h($e['meta_vendas_qtd'] ?? '') ?>">
          </div>
          <div class="col-12 col-sm-4">
            <label class="form-label" for="metaValor">Valor (R$)</label>
            <input class="form-control" id="metaValor" name="meta_vendas_valor" inputmode="decimal" maxlength="20" placeholder="150.000,00" value="<?= h($valorBr($e['meta_vendas_valor'])) ?>">
          </div>
        </div>
      </div>
      <div class="card-footer bg-transparent"><button class="btn btn-primary" type="submit">Salvar meta</button></div>
    </form>
  </div>
  <div class="col-12 col-xl-6">
    <form method="post" action="<?= h(url('/configuracoes/paineis/salvar')) ?>" class="card h-100">
      <?= Csrf::campo() ?>
      <div class="card-body">
        <h2 class="h5">Painel de tráfego</h2>
        <div class="mb-3">
          <label class="form-label" for="metaRoas">Meta de ROAS</label>
          <input class="form-control" id="metaRoas" name="painel_meta_roas" inputmode="decimal" maxlength="6" placeholder="ex.: 4" aria-describedby="metaRoasAjuda" value="<?= h(str_replace('.', ',', $metaRoas)) ?>">
          <p class="form-text" id="metaRoasAjuda">Faturamento de anúncio ÷ investimento. Na tabela por campanha, ROAS igual ou acima fica com seta verde; abaixo, seta vermelha. Vazio = sem destaque.</p>
        </div>
        <div class="mb-0">
          <label class="form-label" for="precoMsg">Preço por mensagem cobrada do WhatsApp (R$)</label>
          <input class="form-control" id="precoMsg" name="painel_whatsapp_preco_msg" inputmode="decimal" maxlength="12" placeholder="ex.: 0,35" aria-describedby="precoMsgAjuda" value="<?= h(str_replace('.', ',', $precoMsg)) ?>">
          <p class="form-text" id="precoMsgAjuda">Usado só para estimar o custo no cartão "Custo do WhatsApp" (quem cobra é a Meta, pela tabela dela). Vazio = mostra só a quantidade.</p>
        </div>
      </div>
      <div class="card-footer bg-transparent"><button class="btn btn-primary" type="submit">Salvar</button></div>
    </form>
  </div>
</div>

<div class="card mt-3">
  <div class="card-body">
    <h2 class="h5">Metas cadastradas</h2>
    <?php if (!$metas): ?>
    <p class="text-body-secondary mb-0">Nenhuma meta cadastrada ainda.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Metas cadastradas">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th scope="col">Mês</th><th scope="col" class="text-end">Quantidade</th><th scope="col" class="text-end">Valor</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead>
        <tbody>
          <?php foreach ($metas as $m): ?>
          <tr>
            <th scope="row"><?= h(PaineisController::mesBr($m['mes'])) ?><?= $m['mes'] === $mesAtual ? ' <span class="badge text-bg-primary">atual</span>' : '' ?></th>
            <td class="text-end"><?= $m['meta_vendas_qtd'] === null ? '—' : (int) $m['meta_vendas_qtd'] ?></td>
            <td class="text-end"><?= h(moeda($m['meta_vendas_valor'])) ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-outline-secondary btn-sm" href="<?= h(url('/configuracoes?aba=metas&mes=' . $m['mes'])) ?>">Editar<span class="visually-hidden"> <?= h(PaineisController::mesBr($m['mes'])) ?></span></a>
              <form method="post" action="<?= h(url('/configuracoes/metas/apagar')) ?>" class="d-inline" data-confirmar="Apagar a meta de <?= h(PaineisController::mesBr($m['mes'])) ?>?">
                <?= Csrf::campo() ?><input type="hidden" name="mes" value="<?= h($m['mes']) ?>">
                <button class="btn btn-outline-danger btn-sm" type="submit">Apagar<span class="visually-hidden"> <?= h(PaineisController::mesBr($m['mes'])) ?></span></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-3">
  <div class="card-body">
    <h2 class="h5">Margem (ROAS sobre margem)</h2>
    <p class="small text-body-secondary">Cada venda de anúncio usa a margem do tipo de produto do lead (segmento), editada em <a class="link-alvo" href="<?= h(url('/configuracoes?aba=listas&tipo=tipo_produto')) ?>">Listas &gt; Tipos de produto</a>. Lead sem tipo de produto ou tipo sem margem usa a margem da linha (<a class="link-alvo" href="<?= h(url('/configuracoes?aba=listas&tipo=linha')) ?>">Listas &gt; Linhas de produto</a>). Sem nenhuma das duas, o painel mostra "—".</p>
    <h3 class="h6">Por tipo de produto</h3>
    <ul class="list-unstyled lista-margens">
      <?php foreach ($tiposMargem as $l): ?>
      <li><?= h($l['valor']) ?>: <strong><?= $l['margem_percentual'] === null ? 'não informada' : h(PainelFormato::num((float) $l['margem_percentual'], 1) . '%') ?></strong></li>
      <?php endforeach; ?>
    </ul>
    <h3 class="h6">Por linha (quando o tipo de produto não tem margem)</h3>
    <ul class="list-unstyled mb-0 lista-margens">
      <?php foreach ($linhasMargem as $l): ?>
      <li><?= h($l['valor']) ?>: <strong><?= $l['margem_percentual'] === null ? 'não informada' : h(PainelFormato::num((float) $l['margem_percentual'], 1) . '%') ?></strong></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

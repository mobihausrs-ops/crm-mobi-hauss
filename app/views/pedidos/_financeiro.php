<?php
// Lote 3 (3.1): bloco "Financeiro" da ficha do pedido. $p (pedido no escopo), $fin (FinanceiroController::bloco ou null)
// O CRM só registra o combinado e o recebido: não cobra e não envia mensagem ao cliente.
if ($fin === null) {
    echo '<section class="card mt-3" id="financeiro"><div class="card-body small text-body-secondary">Financeiro: atualização do banco em andamento. Volte em alguns minutos.</div></section>';
    return;
}
$id = (int) $p['id'];
$base = url('/pedidos/' . $id . '/financeiro');
$br = static fn(int $c): string => Dinheiro::br($c);
$hoje = $fin['hoje'];
$limite = (new DateTimeImmutable($hoje))->modify('+' . (int) $fin['diasAviso'] . ' days')->format('Y-m-d');
$ativas = array_values(array_filter($fin['parcelas'], static fn($x) => $x['status'] !== 'cancelada'));
$canceladas = array_values(array_filter($fin['parcelas'], static fn($x) => $x['status'] === 'cancelada'));
$n = $fin['numParcelas'];
?>
<section class="card mt-3" id="financeiro" aria-labelledby="tFinanceiro">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <h2 class="h6 mb-0 flex-grow-1" id="tFinanceiro"><i class="bi bi-cash-coin" aria-hidden="true"></i> Financeiro</h2>
      <a class="small link-alvo" href="<?= h(url('/financeiro')) ?>">Ver todas as parcelas</a>
    </div>
    <p class="small text-body-secondary">Aqui você só <strong>registra</strong> a entrada, as parcelas combinadas e o que o cliente já pagou. O CRM não cobra, não emite boleto e não envia mensagem.</p>
    <div class="row g-2 mb-3 text-center">
      <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-body-secondary">Valor da venda</div><div class="fw-semibold"><?= h($fin['venda'] > 0 ? $br($fin['venda']) : '—') ?></div></div></div>
      <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-body-secondary">Recebido</div><div class="fw-semibold text-success"><?= h($br($fin['recebido'])) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-body-secondary">Saldo</div><div class="fw-semibold"><?= h($br($fin['saldo'])) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-body-secondary">Atrasado</div><div class="fw-semibold<?= $fin['atrasado'] > 0 ? ' text-danger' : '' ?>"><?= h($br($fin['atrasado'])) ?></div></div></div>
    </div>
    <?php if ($fin['venda'] <= 0): ?>
    <div class="alert alert-warning small">A venda está sem valor. Corrija o valor na ficha do cliente para montar o plano e registrar recebimentos.</div>
    <?php elseif ($ativas && $fin['planejado'] !== $fin['venda']): ?>
    <div class="alert alert-warning small" role="status">O plano soma <?= h($br($fin['planejado'])) ?> e a venda é <?= h($br($fin['venda'])) ?>. Refaça o plano para conferir.</div>
    <?php elseif (!$ativas && !$fin['cancelado']): ?>
    <div class="alert alert-info small">Ainda não há plano de pagamento. Monte abaixo a entrada e as parcelas combinadas com o cliente.</div>
    <?php endif; ?>

    <?php if ($ativas): ?>
    <h3 class="h6 mt-2">Entrada e parcelas</h3>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-2">
        <thead><tr><th scope="col">Parcela</th><th scope="col">Vencimento</th><th scope="col" class="text-end">Valor</th></tr></thead>
        <tbody>
        <?php foreach ($ativas as $x):
            $falta = (int) $x['falta'];
            if ($x['status'] === 'paga') { [$cls, $sit] = ['text-bg-success', 'Paga em ' . date('d/m/y', strtotime((string) $x['paga_em']))]; }
            elseif ($x['vencimento'] < $hoje) { [$cls, $sit] = ['text-bg-danger', 'Atrasada']; }
            elseif ($x['vencimento'] <= $limite) { [$cls, $sit] = ['text-bg-warning', 'Vence em breve']; }
            else { [$cls, $sit] = ['text-bg-light border', 'Em aberto']; } ?>
          <tr>
            <td><?= $x['tipo'] === 'entrada' ? 'Entrada' : (int) $x['numero'] . '/' . $n ?><div class="small text-body-secondary"><?= h(Financeiro::FORMAS[$x['forma']] ?? $x['forma']) ?></div></td>
            <td><?= h(date('d/m/Y', strtotime((string) $x['vencimento']))) ?><div><span class="badge text-wrap text-start <?= $cls ?>"><?= h($sit) ?></span></div></td>
            <td class="text-end text-nowrap"><?= h($br(Dinheiro::doBanco($x['valor']))) ?><?php if ($x['status'] === 'aberta' && Dinheiro::doBanco($x['recebido']) > 0): ?><div class="small text-body-secondary">faltam <?= h($br($falta)) ?></div><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <?php if ($canceladas): ?>
    <details class="small mb-2">
      <summary class="link-alvo"><?= count($canceladas) ?> parcela(s) cancelada(s)</summary>
      <ul class="list-unstyled mt-1 mb-0">
        <?php foreach ($canceladas as $x): ?>
        <li><?= $x['tipo'] === 'entrada' ? 'Entrada' : 'Parcela ' . (int) $x['numero'] ?> · <?= h(date('d/m/Y', strtotime((string) $x['vencimento']))) ?> · <?= h($br(Dinheiro::doBanco($x['valor']))) ?> · <?= h($x['cancelada_motivo'] ?? 'Cancelada') ?></li>
        <?php endforeach; ?>
      </ul>
    </details>
    <?php endif; ?>

    <h3 class="h6 mt-3">Recebimentos</h3>
    <?php if (!$fin['recebimentos']): ?>
    <p class="small text-body-secondary">Nenhum recebimento registrado.</p>
    <?php else: ?>
    <ul class="list-group mb-2">
      <?php foreach ($fin['recebimentos'] as $r): $est = $r['estornado_em'] !== null; ?>
      <li class="list-group-item">
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <div class="flex-grow-1<?= $est ? ' text-decoration-line-through text-body-secondary' : '' ?>">
            <span class="fw-semibold"><?= h($br(Dinheiro::doBanco($r['valor']))) ?></span> · <?= h(date('d/m/Y', strtotime((string) $r['data_recebimento']))) ?> · <?= h(Financeiro::FORMAS[$r['forma']] ?? $r['forma']) ?>
            <div class="small text-body-secondary">Registrado por <?= h($r['criado_por_nome'] ?? '—') ?><?= $r['observacao'] !== null ? ' · ' . h($r['observacao']) : '' ?></div>
          </div>
          <?php if ($est): ?>
          <span class="badge text-bg-secondary">Estornado</span>
          <?php endif; ?>
        </div>
        <?php if ($est): ?>
        <div class="small text-body-secondary">Estornado em <?= h(data_br($r['estornado_em'], 'd/m/Y')) ?> por <?= h($r['estornado_por_nome'] ?? '—') ?>: <?= h($r['estorno_motivo']) ?></div>
        <?php elseif ($fin['gestor']): ?>
        <details class="mt-1">
          <summary class="small link-alvo">Estornar</summary>
          <form method="post" action="<?= h($base . '/estornar') ?>" class="d-flex flex-wrap gap-2 align-items-end mt-1">
            <?= Csrf::campo() ?>
            <input type="hidden" name="recebimento_id" value="<?= (int) $r['id'] ?>">
            <div class="flex-grow-1">
              <label class="form-label small" for="estMot<?= (int) $r['id'] ?>">Motivo do estorno</label>
              <input class="form-control" id="estMot<?= (int) $r['id'] ?>" name="motivo" maxlength="255" required minlength="3">
            </div>
            <button class="btn btn-outline-danger" type="submit">Estornar</button>
          </form>
        </details>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if ($fin['cancelado']): ?>
    <div class="alert alert-secondary small mb-0">Venda cancelada: as parcelas em aberto foram canceladas e a comissão pendente foi estornada. Os recebimentos continuam registrados.</div>
    <?php elseif ($fin['venda'] > 0): ?>
    <div class="row g-3 mt-1">
      <div class="col-12 col-lg-6">
        <form method="post" action="<?= h($base . '/receber') ?>" class="border rounded p-2">
          <?= Csrf::campo() ?>
          <h3 class="h6">Registrar recebimento</h3>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label" for="recData">Data</label>
              <input type="date" class="form-control" id="recData" name="data" value="<?= h($hoje) ?>" max="<?= h($hoje) ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label" for="recValor">Valor (R$)</label>
              <input class="form-control" id="recValor" name="valor" inputmode="decimal" maxlength="20" required placeholder="0,00" aria-describedby="recAjuda">
            </div>
            <div class="col-12">
              <label class="form-label" for="recForma">Forma</label>
              <select class="form-select" id="recForma" name="forma" required>
                <?php foreach (Financeiro::FORMAS as $k => $r): ?><option value="<?= h($k) ?>"><?= h($r) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label" for="recObs">Observação (opcional)</label>
              <input class="form-control" id="recObs" name="observacao" maxlength="255">
            </div>
          </div>
          <div class="form-text" id="recAjuda">Saldo: <?= h($br($fin['saldo'])) ?>. O valor abate as parcelas em ordem (entrada primeiro).</div>
          <button class="btn btn-success mt-2" type="submit"<?= $fin['saldo'] <= 0 ? ' disabled' : '' ?>>Registrar recebimento</button>
        </form>
      </div>
      <div class="col-12 col-lg-6">
        <details class="border rounded p-2"<?= !$ativas ? ' open' : '' ?>>
          <summary class="h6 mb-0 link-alvo"><?= $ativas ? 'Refazer o plano de pagamento' : 'Montar o plano de pagamento' ?></summary>
          <form method="post" action="<?= h($base . '/plano') ?>" class="mt-2">
            <?= Csrf::campo() ?>
            <div class="row g-2">
              <div class="col-12 col-sm-4">
                <label class="form-label" for="plEntrada">Entrada (R$)</label>
                <input class="form-control" id="plEntrada" name="entrada" inputmode="decimal" maxlength="20" placeholder="0,00">
              </div>
              <div class="col-6 col-sm-4">
                <label class="form-label" for="plEntData">Data da entrada</label>
                <input type="date" class="form-control" id="plEntData" name="entrada_data" value="<?= h($hoje) ?>">
              </div>
              <div class="col-6 col-sm-4">
                <label class="form-label" for="plEntForma">Forma</label>
                <select class="form-select" id="plEntForma" name="entrada_forma">
                  <?php foreach (Financeiro::FORMAS as $k => $r): ?><option value="<?= h($k) ?>"><?= h($r) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div class="col-12 col-sm-4">
                <label class="form-label" for="plQtd">Parcelas</label>
                <input type="number" class="form-control" id="plQtd" name="qtd" min="0" max="<?= Financeiro::MAX_PARCELAS ?>" value="0" inputmode="numeric">
              </div>
              <div class="col-6 col-sm-4">
                <label class="form-label" for="plPrimeiro">1º vencimento</label>
                <input type="date" class="form-control" id="plPrimeiro" name="primeiro">
              </div>
              <div class="col-6 col-sm-4">
                <label class="form-label" for="plForma">Forma</label>
                <select class="form-select" id="plForma" name="forma">
                  <?php foreach (Financeiro::FORMAS as $k => $r): ?><option value="<?= h($k) ?>"><?= h($r) ?></option><?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-text">As parcelas vencem todo mês no mesmo dia e dividem igualmente o que falta (venda − parcelas já pagas − entrada).<?= $ativas ? ' Refazer o plano cancela as parcelas em aberto (ficam no histórico); as pagas continuam.' : '' ?> Avisos: tarefa para o vendedor <?= (int) $fin['diasAviso'] ?> dia(s) antes do vencimento e quando atrasar.</div>
            <button class="btn btn-primary mt-2" type="submit">Salvar plano</button>
          </form>
        </details>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>

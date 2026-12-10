<?php
// Lote 4 (4.4): custo das assistências por linha do produto no período (só gestor; o gancho em paineis/posvenda confere).
// $f (filtros do painel). Data de referência: resolução da assistência; sem resolução, a abertura.
if (!Acesso::ehGestor() || !EquipesMontagem::disponivel()) {
    return;
}
$d = AssistenciaCustos::porLinha($f);
$br = static fn(int $c): string => Dinheiro::br($c);
?>
<section class="card mb-4" aria-labelledby="tituloCustoAssist">
  <div class="card-body">
    <h2 class="h5 mb-1" id="tituloCustoAssist">Custo das assistências por linha</h2>
    <p class="small text-body-secondary mb-2">Só o gestor vê. Assistências com custo lançado, resolvidas no período (as ainda abertas contam pela data de abertura). Linha = a escolhida no custo da assistência.</p>
    <?php if (!$d['linhas']): ?>
    <p class="text-body-secondary mb-0">Nenhum custo de assistência lançado neste período.</p>
    <?php else: ?>
    <div class="table-responsive tabela-rolavel" tabindex="0" role="region" aria-label="Custo das assistências por linha">
      <table class="table table-sm tabela-painel mb-0">
        <thead><tr><th scope="col">Linha</th><th scope="col" class="text-end">Assistências</th><th scope="col" class="text-end">Peças</th><th scope="col" class="text-end">Mão de obra</th><th scope="col" class="text-end">Total</th></tr></thead>
        <tbody>
          <?php foreach ($d['linhas'] as $l): ?>
          <tr>
            <th scope="row"><?= h($l['linha'] ?? 'Sem linha') ?></th>
            <td class="text-end"><?= (int) $l['n'] ?></td>
            <td class="text-end text-nowrap"><?= h($br($l['pecas'])) ?></td>
            <td class="text-end text-nowrap"><?= h($br($l['mao_obra'])) ?></td>
            <td class="text-end text-nowrap fw-semibold"><?= h($br($l['total'])) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th scope="row">Total</th><td class="text-end"><?= (int) $d['total']['n'] ?></td><td class="text-end text-nowrap"><?= h($br($d['total']['pecas'])) ?></td><td class="text-end text-nowrap"><?= h($br($d['total']['mao_obra'])) ?></td><td class="text-end text-nowrap fw-semibold"><?= h($br($d['total']['total'])) ?></td></tr></tfoot>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>

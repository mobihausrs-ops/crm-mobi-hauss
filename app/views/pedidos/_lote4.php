<?php
// Lote 4: bloco da ficha do pedido: fichas de medição e montagens (4.1, 4.3) e custo das assistências (4.4).
// $p (pedido no escopo), $assistencias (do pedido, no escopo). Sem a migration 017 mostra só um aviso.
if (!EquipesMontagem::disponivel()) {
    echo '<section class="card mt-3"><div class="card-body small text-body-secondary">Medição, montagem e custos: atualização do banco em andamento. Volte em alguns minutos.</div></section>';
    return;
}
$pid = (int) $p['id'];
$opId = (int) $p['oportunidade_id'];
$medicoes = Medicoes::daOportunidade($opId);
$montagens = Montagens::doPedido($pid, $opId);
$custos = AssistenciaCustos::dasAssistencias(array_column($assistencias, 'id'));
$linhas = ListaRepository::doTipo('linha', true);
$linhaPadrao = (int) Db::valor('SELECT linha_principal_id FROM oportunidades WHERE id = ?', [$opId]);
$br = static fn($v): string => Dinheiro::br(Dinheiro::doBanco($v));
$num = static fn($v): string => rtrim(rtrim(str_replace('.', ',', (string) $v), '0'), ',');
$linhaPeca = static function (array $x = []) use ($num): void { ?>
  <div class="row g-2 mb-2" data-linha>
    <div class="col-12 col-sm-6"><label class="form-label small mb-0 d-block">Peça<input class="form-control" name="peca_descricao[]" maxlength="150" value="<?= h($x['descricao'] ?? '') ?>"></label></div>
    <div class="col-4 col-sm-2"><label class="form-label small mb-0 d-block">Qtd.<input class="form-control" name="peca_qtd[]" inputmode="decimal" maxlength="12" value="<?= h(isset($x['quantidade']) ? $num($x['quantidade']) : '') ?>"></label></div>
    <div class="col-6 col-sm-3"><label class="form-label small mb-0 d-block">Custo unit. (R$)<input class="form-control" name="peca_unit[]" inputmode="decimal" maxlength="20" value="<?= h(isset($x['custo_unitario']) ? str_replace('.', ',', (string) $x['custo_unitario']) : '') ?>"></label></div>
    <div class="col-2 col-sm-1 d-flex align-items-end"><button class="btn btn-outline-danger link-alvo w-100" type="button" data-remover-linha aria-label="Remover peça" title="Remover"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
  </div>
<?php };
?>
<section class="card mt-3" id="montagem" aria-labelledby="tMontagem">
  <div class="card-body">
    <h2 class="h6" id="tMontagem"><i class="bi bi-tools" aria-hidden="true"></i> Medição e montagem</h2>
    <h3 class="small fw-semibold mb-1">Fichas de medição</h3>
    <?php if (!$medicoes): ?><p class="small text-body-secondary">Nenhuma ficha de medição. Abra pelo compromisso de medição ou pela ficha do cliente.</p><?php else: ?>
    <ul class="list-unstyled mb-2">
      <?php foreach ($medicoes as $md): ?><li><a class="link-alvo" href="<?= h(url('/medicoes/' . (int) $md['id'])) ?>">Medição de <?= h(data_br($md['compromisso_inicio'] ?? $md['criado_em'], 'd/m/Y')) ?> · <?= (int) $md['ambientes'] ?> <?= (int) $md['ambientes'] === 1 ? 'ambiente' : 'ambientes' ?></a></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <h3 class="small fw-semibold mb-1">Montagens</h3>
    <?php if (!$montagens): ?><p class="small text-body-secondary mb-0">Nenhuma montagem agendada. Agende pela agenda (tipo Montagem) e escolha a equipe.</p><?php else: ?>
    <ul class="list-group">
      <?php foreach ($montagens as $mt): ?>
      <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
        <span class="flex-grow-1"><?= h(data_br($mt['inicio'])) ?> · <?= h($mt['equipe_nome'] ?? 'sem equipe') ?>
          <?php if ($mt['concluida_em']): ?><span class="badge text-bg-success">Concluída <?= h(data_br($mt['concluida_em'], 'd/m H:i')) ?></span><?php else: ?><span class="badge text-bg-light border"><?= h(CompromissoRepository::STATUS[$mt['status']] ?? $mt['status']) ?></span><?php endif; ?>
        </span>
        <?php if ($mt['concluida_em']): ?><a class="btn btn-outline-primary btn-sm link-alvo" href="<?= h(url('/montagem/' . (int) $mt['id'] . '/termo')) ?>">Termo de entrega</a><?php endif; ?>
        <a class="btn btn-outline-secondary btn-sm link-alvo" href="<?= h(url('/montagem/' . (int) $mt['id'])) ?>">Abrir</a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</section>

<?php if ($assistencias): ?>
<section class="card mt-3" id="custos" aria-labelledby="tCustos">
  <div class="card-body">
    <h2 class="h6" id="tCustos"><i class="bi bi-wrench" aria-hidden="true"></i> Custo das assistências</h2>
    <p class="small text-body-secondary">Peças usadas e mão de obra de cada assistência. O total é calculado pelo sistema.</p>
    <?php foreach ($assistencias as $a): $aid = (int) $a['id']; $cu = $custos[$aid]['custo'] ?? null; $pecas = $custos[$aid]['pecas'] ?? []; ?>
    <div class="border rounded p-2 mb-2">
      <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="fw-semibold flex-grow-1"><?= h(PedidoRepository::TIPOS_ASSISTENCIA[$a['tipo']] ?? $a['tipo']) ?> · aberta em <?= h(data_br($a['aberta_em'], 'd/m/Y')) ?></span>
        <span><?= $cu ? 'Total ' . h($br($cu['total'])) . ($cu['linha'] ? ' · ' . h($cu['linha']) : '') : '<span class="text-body-secondary">Sem custo lançado</span>' ?></span>
      </div>
      <?php if ($pecas): ?>
      <ul class="small mb-1"><?php foreach ($pecas as $pc): ?><li><?= h($pc['descricao']) ?>: <?= h($num($pc['quantidade'])) ?> × <?= h($br($pc['custo_unitario'])) ?> = <?= h($br($pc['total'])) ?></li><?php endforeach; ?>
        <li>Mão de obra: <?= h($br($cu['mao_obra'] ?? 0)) ?></li></ul>
      <?php endif; ?>
      <details>
        <summary class="link-alvo"><?= $cu ? 'Editar custo' : 'Lançar custo' ?></summary>
        <form method="post" action="<?= h(url('/assistencias/' . $aid . '/custos')) ?>" class="mt-1">
          <?= Csrf::campo() ?>
          <div class="row g-2 mb-2">
            <div class="col-12 col-sm-6">
              <label class="form-label" for="cuLinha<?= $aid ?>">Linha do produto</label>
              <select class="form-select" id="cuLinha<?= $aid ?>" name="linha_id">
                <option value="">Sem linha</option>
                <?php $sel = $cu ? (int) $cu['linha_id'] : $linhaPadrao; foreach ($linhas as $l): ?><option value="<?= (int) $l['id'] ?>"<?= $sel === (int) $l['id'] ? ' selected' : '' ?>><?= h($l['valor']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-sm-6">
              <label class="form-label" for="cuMo<?= $aid ?>">Mão de obra (R$)</label>
              <input class="form-control" id="cuMo<?= $aid ?>" name="mao_obra" inputmode="decimal" maxlength="20" value="<?= h($cu ? str_replace('.', ',', (string) $cu['mao_obra']) : '') ?>">
            </div>
          </div>
          <div id="pecas<?= $aid ?>"><?php foreach ($pecas ?: [[]] as $pc) { $linhaPeca($pc); } ?></div>
          <template id="tplPeca<?= $aid ?>"><?php $linhaPeca(); ?></template>
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-secondary link-alvo" type="button" data-add-linha="tplPeca<?= $aid ?>" data-alvo="pecas<?= $aid ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Peça</button>
            <button class="btn btn-primary link-alvo" type="submit">Salvar custo</button>
          </div>
        </form>
      </details>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<script src="<?= h(asset('js/obra.js')) ?>"></script>

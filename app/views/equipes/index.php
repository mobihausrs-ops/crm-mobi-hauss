<?php
// Lote 4 (4.2): equipes de montagem (só gestor). $equipes (com membros), $livres (montadores sem equipe), $checklist
$campos = static function (array $e, string $suf): void { ?>
  <div class="col-12 col-md-6">
    <label class="form-label" for="eqNome<?= $suf ?>">Nome da equipe</label>
    <input class="form-control" id="eqNome<?= $suf ?>" name="nome" maxlength="80" required value="<?= h($e['nome'] ?? '') ?>">
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="eqTipo<?= $suf ?>">Tipo</label>
    <select class="form-select" id="eqTipo<?= $suf ?>" name="tipo">
      <?php foreach (EquipesMontagem::TIPOS as $k => $rot): ?><option value="<?= h($k) ?>"<?= ($e['tipo'] ?? 'propria') === $k ? ' selected' : '' ?>><?= h($rot) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="eqTel<?= $suf ?>">Telefone de contato</label>
    <input class="form-control" id="eqTel<?= $suf ?>" name="telefone" maxlength="30" inputmode="tel" autocomplete="off" value="<?= h($e['telefone'] ?? '') ?>">
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label" for="eqObs<?= $suf ?>">Observação</label>
    <input class="form-control" id="eqObs<?= $suf ?>" name="observacao" maxlength="255" value="<?= h($e['observacao'] ?? '') ?>">
  </div>
  <div class="col-12">
    <div class="form-check form-switch">
      <input class="form-check-input" type="checkbox" role="switch" id="eqAtivo<?= $suf ?>" name="ativo" value="1"<?= (int) ($e['ativo'] ?? 1) ? ' checked' : '' ?>>
      <label class="form-check-label" for="eqAtivo<?= $suf ?>">Equipe ativa</label>
    </div>
  </div>
<?php };
?>
<p class="text-body-secondary">Cadastre as equipes que montam os móveis. Na agenda, escolha a equipe de cada montagem: o sistema <strong>não deixa</strong> a mesma equipe ter duas montagens no mesmo horário. Para o montador usar o celular, crie o usuário com perfil <strong>Montador</strong> em <a href="<?= h(url('/usuarios/novo')) ?>">Usuários</a> e inclua-o na equipe abaixo: ele verá só as montagens de hoje da equipe.</p>

<div class="row g-3">
  <div class="col-12 col-xl-8">
    <?php if (!$equipes): ?><div class="alert alert-light border" role="status">Nenhuma equipe cadastrada ainda.</div><?php endif; ?>
    <?php foreach ($equipes as $e): $eid = (int) $e['id']; ?>
    <section class="card mb-3" aria-labelledby="eqT<?= $eid ?>">
      <div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <h2 class="h6 mb-0 flex-grow-1" id="eqT<?= $eid ?>"><?= h($e['nome']) ?></h2>
          <span class="badge text-bg-light border"><?= h(EquipesMontagem::TIPOS[$e['tipo']] ?? $e['tipo']) ?></span>
          <?php if (!(int) $e['ativo']): ?><span class="badge text-bg-secondary">Inativa</span><?php endif; ?>
        </div>
        <?php if ($e['telefone']): ?><div class="small"><i class="bi bi-telephone" aria-hidden="true"></i> <?= h($e['telefone']) ?></div><?php endif; ?>
        <?php if ($e['observacao']): ?><div class="small text-body-secondary"><?= h($e['observacao']) ?></div><?php endif; ?>
        <h3 class="small fw-semibold mt-2 mb-1">Membros</h3>
        <?php if (!$e['membros']): ?><p class="small text-body-secondary mb-1">Nenhum membro.</p><?php else: ?>
        <ul class="list-group mb-2">
          <?php foreach ($e['membros'] as $m): ?>
          <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
            <span class="flex-grow-1"><?= h($m['nome']) ?>
              <?php if ($m['usuario_id'] !== null): ?><span class="badge text-bg-primary">usuário montador<?= (int) $m['usuario_ativo'] ? '' : ' (inativo)' ?></span> <span class="small text-body-secondary"><?= h($m['usuario_email']) ?></span><?php endif; ?>
            </span>
            <form method="post" action="<?= h(url('/equipes/membros/' . (int) $m['id'] . '/apagar')) ?>">
              <?= Csrf::campo() ?>
              <button class="btn btn-outline-danger btn-sm link-alvo" type="submit" data-confirmar="Tirar <?= h($m['nome']) ?> da equipe?">Tirar</button>
            </form>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <details>
          <summary class="link-alvo">Incluir membro</summary>
          <form method="post" action="<?= h(url('/equipes/' . $eid . '/membros')) ?>" class="row g-2 mt-1">
            <?= Csrf::campo() ?>
            <div class="col-12 col-md-6">
              <label class="form-label" for="mbNome<?= $eid ?>">Nome</label>
              <input class="form-control" id="mbNome<?= $eid ?>" name="nome" maxlength="120" autocomplete="off" aria-describedby="mbAj<?= $eid ?>">
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label" for="mbUsu<?= $eid ?>">Usuário montador (opcional)</label>
              <select class="form-select" id="mbUsu<?= $eid ?>" name="usuario_id">
                <option value="">Sem acesso ao celular</option>
                <?php foreach ($livres as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['nome']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 form-text" id="mbAj<?= $eid ?>">Com o usuário escolhido, o nome pode ficar vazio (usa o do usuário). Cada montador fica em uma equipe só.</div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Incluir</button></div>
          </form>
        </details>
        <details>
          <summary class="link-alvo">Editar equipe</summary>
          <form method="post" action="<?= h(url('/equipes/salvar')) ?>" class="row g-2 mt-1">
            <?= Csrf::campo() ?><input type="hidden" name="id" value="<?= $eid ?>">
            <?php $campos($e, (string) $eid); ?>
            <div class="col-12"><button class="btn btn-primary" type="submit">Salvar equipe</button></div>
          </form>
        </details>
      </div>
    </section>
    <?php endforeach; ?>
  </div>
  <div class="col-12 col-xl-4">
    <section class="card mb-3" aria-labelledby="tNova">
      <div class="card-body">
        <h2 class="h6" id="tNova">Nova equipe</h2>
        <form method="post" action="<?= h(url('/equipes/salvar')) ?>" class="row g-2">
          <?= Csrf::campo() ?>
          <?php $campos([], 'Nova'); ?>
          <div class="col-12"><button class="btn btn-primary w-100" type="submit">Cadastrar equipe</button></div>
        </form>
      </div>
    </section>
    <section class="card mb-3" id="checklist" aria-labelledby="tCheck">
      <div class="card-body">
        <h2 class="h6" id="tCheck">Checklist da montagem</h2>
        <p class="small text-body-secondary">Itens que o montador confere em cada ambiente antes de pedir a assinatura do cliente. Um por linha (até <?= EquipesMontagem::MAX_ITENS_CHECKLIST ?>). Vale para as montagens ainda não concluídas; o termo já assinado não muda.</p>
        <form method="post" action="<?= h(url('/equipes/checklist')) ?>">
          <?= Csrf::campo() ?>
          <label class="form-label" for="ckItens">Itens</label>
          <textarea class="form-control" id="ckItens" name="itens" rows="7" maxlength="5000"><?= h(implode("\n", $checklist)) ?></textarea>
          <button class="btn btn-primary w-100 mt-2" type="submit">Salvar checklist</button>
        </form>
      </div>
    </section>
  </div>
</div>

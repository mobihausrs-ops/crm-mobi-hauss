<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <p class="mb-0 text-body-secondary">O perfil vendedor vê só os próprios leads e as tarefas atribuídas a ele. O comercial vê o mesmo que o vendedor, sem o financeiro e as comissões. O gestor vê tudo.</p>
  <a class="btn btn-primary" href="<?= h(url('/usuarios/novo')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Novo usuário</a>
</div>

<!-- Celular: cartões -->
<ul class="list-group d-md-none">
  <?php foreach ($usuarios as $u): ?>
  <li class="list-group-item d-flex align-items-center gap-2">
    <div class="flex-grow-1 text-break">
      <div class="fw-semibold"><?= h($u['nome']) ?></div>
      <div class="small text-body-secondary"><?= h($u['email']) ?></div>
      <div class="small"><?= h(ucfirst($u['perfil'])) ?> · <?= (int) $u['ativo'] ? 'Ativo' : 'Inativo' ?> · Último acesso: <?= h(data_br($u['ultimo_login_em'])) ?: '—' ?></div>
    </div>
    <a class="btn btn-outline-primary" href="<?= h(url('/usuarios/' . (int) $u['id'] . '/editar')) ?>" aria-label="Editar <?= h($u['nome']) ?>">Editar</a>
  </li>
  <?php endforeach; ?>
</ul>

<!-- Computador: tabela -->
<div class="table-responsive d-none d-md-block">
  <table class="table align-middle bg-white">
    <thead><tr><th scope="col">Nome</th><th scope="col">E-mail</th><th scope="col">Perfil</th><th scope="col">Situação</th><th scope="col">Último acesso</th><th scope="col"><span class="visually-hidden">Ações</span></th></tr></thead>
    <tbody>
    <?php foreach ($usuarios as $u): ?>
      <tr>
        <td><?= h($u['nome']) ?></td>
        <td><?= h($u['email']) ?></td>
        <td><?= h(ucfirst($u['perfil'])) ?></td>
        <td><?= (int) $u['ativo'] ? 'Ativo' : 'Inativo' ?></td>
        <td><?= h(data_br($u['ultimo_login_em'])) ?: '—' ?></td>
        <td class="text-end"><a class="btn btn-outline-primary" href="<?= h(url('/usuarios/' . (int) $u['id'] . '/editar')) ?>" aria-label="Editar <?= h($u['nome']) ?>">Editar</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

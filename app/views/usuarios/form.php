<div class="row">
  <div class="col-12 col-md-8 col-lg-6">
    <form method="post" action="<?= h(url('/usuarios/salvar')) ?>" class="card">
      <?= Csrf::campo() ?>
      <?php if (!empty($u['id'])): ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><?php endif; ?>
      <div class="card-body">
        <div class="mb-3">
          <label class="form-label" for="nome">Nome</label>
          <input class="form-control" id="nome" name="nome" maxlength="120" required value="<?= h($u['nome']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label" for="email">E-mail</label>
          <input type="email" class="form-control" id="email" name="email" maxlength="190" required autocomplete="off" value="<?= h($u['email']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label" for="perfil">Perfil</label>
          <select class="form-select" id="perfil" name="perfil">
            <option value="gestor"<?= $u['perfil'] === 'gestor' ? ' selected' : '' ?>>Gestor (vê tudo)</option>
            <option value="vendedor"<?= $u['perfil'] === 'vendedor' ? ' selected' : '' ?>>Vendedor (só os próprios leads)</option>
            <?php if (EquipesMontagem::disponivel() || $u['perfil'] === 'comercial'): /* perfil comercial: migration 019; mesma condição do montador (banco em dia) */ ?><option value="comercial"<?= $u['perfil'] === 'comercial' ? ' selected' : '' ?>>Comercial (só os próprios leads, sem financeiro e comissões)</option><?php endif; ?>
            <?php if (EquipesMontagem::disponivel() || $u['perfil'] === 'montador'): /* Lote 4 (4.3); o perfil atual sempre aparece */ ?><option value="montador"<?= $u['perfil'] === 'montador' ? ' selected' : '' ?>>Montador (só as montagens do dia da equipe; ligue à equipe em Equipes de montagem)</option><?php endif; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label" for="senha"><?= empty($u['id']) ? 'Senha inicial' : 'Nova senha (deixe em branco para manter)' ?></label>
          <input type="password" class="form-control" id="senha" name="senha" maxlength="200" autocomplete="new-password" aria-describedby="regrasSenha"<?= empty($u['id']) ? ' required' : '' ?>>
          <?php View::partial('regras_senha'); ?>
        </div>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" role="switch" id="ativo" name="ativo" value="1"<?= (int) $u['ativo'] ? ' checked' : '' ?>>
          <label class="form-check-label" for="ativo">Usuário ativo</label>
        </div>
      </div>
      <div class="card-footer bg-transparent d-flex gap-2">
        <button class="btn btn-primary" type="submit">Salvar</button>
        <a class="btn btn-outline-secondary" href="<?= h(url('/usuarios')) ?>">Cancelar</a>
      </div>
    </form>
  </div>
</div>

<?php
$usuario = Auth::usuario();
$menuAtivo = $menuAtivo ?? '';
$menu = [
    ['inicio', '/', 'bi-house', 'Início'],
    ['conversas', '/conversas', 'bi-whatsapp', 'Conversas'],
    ['kanban', '/kanban', 'bi-kanban', 'Kanban'],
    ['leads', '/leads', 'bi-people', 'Leads'],
    ['tarefas', '/tarefas', 'bi-check2-square', 'Tarefas'],
    ['trafego', '/painel/trafego', 'bi-graph-up-arrow', 'Painel de tráfego'],
    ['atendimento', '/painel/atendimento', 'bi-headset', 'Painel de atendimento'],
];
if (Acesso::ehGestor()) {
    $menu[] = ['configuracoes', '/configuracoes', 'bi-gear', 'Configurações'];
}
// Contadores do cabeçalho (zerados até as etapas 3 e 4)
$tarefasHoje = 0;
$conversasSemResposta = 0;
?>
<!doctype html>
<html lang="pt-BR">
<head>
<?php View::partial('head', ['titulo' => $titulo ?? '']); ?>
</head>
<body class="app" data-base="<?= h(rtrim(url('/'), '/')) ?>">
<a class="visually-hidden-focusable" href="#conteudo">Pular para o conteúdo</a>

<aside class="offcanvas-lg offcanvas-start menu-lateral" tabindex="-1" id="menuLateral" aria-labelledby="menuLateralTitulo">
  <div class="offcanvas-header">
    <span class="offcanvas-title marca" id="menuLateralTitulo">Mobi Hauss</span>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#menuLateral" aria-label="Fechar menu"></button>
  </div>
  <div class="offcanvas-body d-flex flex-column p-0">
    <div class="marca d-none d-lg-flex align-items-center px-3">
      <span class="marca-texto">Mobi Hauss</span>
    </div>
    <nav aria-label="Menu principal">
      <ul class="nav flex-column">
        <?php foreach ($menu as [$chave, $link, $icone, $rotulo]): ?>
        <li class="nav-item">
          <a class="nav-link<?= $menuAtivo === $chave ? ' active' : '' ?>" href="<?= h(url($link)) ?>"<?= $menuAtivo === $chave ? ' aria-current="page"' : '' ?> title="<?= h($rotulo) ?>">
            <i class="bi <?= h($icone) ?>" aria-hidden="true"></i><span class="rotulo"><?= h($rotulo) ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <button type="button" class="btn recolher d-none d-lg-flex mt-auto" id="recolherMenu" aria-pressed="false" aria-label="Recolher menu" title="Recolher menu">
      <i class="bi bi-chevron-double-left" aria-hidden="true"></i><span class="rotulo">Recolher menu</span>
    </button>
  </div>
</aside>

<div class="area-principal">
  <header class="cabecalho d-flex align-items-center gap-2 px-2 px-md-3">
    <button class="btn btn-icone d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral" aria-controls="menuLateral" aria-label="Abrir menu">
      <i class="bi bi-list fs-4" aria-hidden="true"></i>
    </button>
    <h1 class="h5 mb-0 text-truncate flex-grow-1"><?= h($titulo ?? '') ?></h1>
    <button class="btn btn-primary btn-nova-oportunidade" type="button" data-nova-oportunidade aria-label="Nova oportunidade" title="Nova oportunidade">
      <i class="bi bi-plus-lg" aria-hidden="true"></i><span class="d-none d-md-inline">Nova oportunidade</span>
    </button>
    <a class="btn btn-icone position-relative" href="<?= h(url('/tarefas')) ?>" aria-label="Tarefas de hoje: <?= $tarefasHoje ?>" title="Tarefas de hoje">
      <i class="bi bi-calendar-check fs-5" aria-hidden="true"></i>
      <span class="badge rounded-pill <?= $tarefasHoje ? 'text-bg-primary' : 'text-bg-secondary' ?> contador" aria-hidden="true"><?= $tarefasHoje ?></span>
    </a>
    <a class="btn btn-icone position-relative" href="<?= h(url('/conversas')) ?>" aria-label="Conversas sem resposta: <?= $conversasSemResposta ?>" title="Conversas sem resposta">
      <i class="bi bi-chat-dots fs-5" aria-hidden="true"></i>
      <span class="badge rounded-pill <?= $conversasSemResposta ? 'text-bg-danger' : 'text-bg-secondary' ?> contador" aria-hidden="true"><?= $conversasSemResposta ?></span>
    </a>
    <div class="dropdown">
      <button class="btn btn-usuario dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-person-circle" aria-hidden="true"></i>
        <span class="d-none d-sm-inline"><?= h($usuario['nome'] ?? '') ?></span>
        <span class="visually-hidden d-sm-none"><?= h($usuario['nome'] ?? '') ?></span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><span class="dropdown-item-text small text-body-secondary"><?= h($usuario['nome'] ?? '') ?> · <?= h(ucfirst((string) ($usuario['perfil'] ?? ''))) ?></span></li>
        <li><a class="dropdown-item" href="<?= h(url('/conta/senha')) ?>"><i class="bi bi-key me-2" aria-hidden="true"></i>Trocar senha</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <form method="post" action="<?= h(url('/sair')) ?>">
            <?= Csrf::campo() ?>
            <button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sair</button>
          </form>
        </li>
      </ul>
    </div>
  </header>

  <main id="conteudo" class="conteudo p-3 p-md-4" tabindex="-1">
    <?php View::partial('flash'); ?>
    <?= $conteudo ?>
  </main>
</div>

<?php View::partial('nova_oportunidade'); ?>
<?php View::partial('scripts', ['usaSortable' => $usaSortable ?? false, 'areaLogada' => true]); ?>
</body>
</html>

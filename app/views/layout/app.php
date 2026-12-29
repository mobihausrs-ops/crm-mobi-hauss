<?php
if (Auth::perfil() === 'montador') { echo View::capturar('montagem/layout', get_defined_vars()); return; } // Lote 4 (4.3): sem menu do CRM
$usuario = Auth::usuario();
$menuAtivo = $menuAtivo ?? '';
$menu = [
    ['inicio', '/', 'bi-house', 'Início'],
    ['relatorio_comercial', '/relatorios/comercial', 'bi-trophy', 'Painel comercial'], // 28/12/2026
    ['conversas', '/conversas', 'bi-whatsapp', 'Conversas'],
    ['kanban', '/kanban', 'bi-kanban', 'Kanban'],
    ['leads', '/leads', 'bi-people', 'Leads'],
    ['tarefas', '/tarefas', 'bi-check2-square', 'Tarefas'],
    ['agenda', '/agenda', 'bi-calendar3', 'Agenda'],
    ['pedidos', '/pedidos', 'bi-box-seam', 'Pedidos'],
    ['financeiro', '/financeiro', 'bi-cash-coin', 'Financeiro'], ['comissoes', '/comissoes', 'bi-percent', 'Comissões'], // Lote 3
    ['trafego', '/painel/trafego', 'bi-graph-up-arrow', 'Painel de tráfego'],
    ['atendimento', '/painel/atendimento', 'bi-headset', 'Painel de atendimento'],
    ['posvenda', '/painel/posvenda', 'bi-clipboard-check', 'Painel de pós-venda'],
    ['painel_financeiro', '/painel/financeiro', 'bi-bar-chart-line', 'Painel financeiro'], // Lote 3 (3.5)
];
if (!Acesso::podeVerFinanceiroPedidos()) { // perfil comercial: sem Financeiro, Comissões e Painel financeiro
    $menu = array_values(array_filter($menu, static fn(array $m): bool => !in_array($m[0], ['financeiro', 'comissoes', 'painel_financeiro'], true)));
}
if (Acesso::ehGestor()) {
    array_splice($menu, 1, 0, [['relatorio_gestao', '/relatorios/gestao', 'bi-easel', 'Relatório de gestão']]); // 28/12/2026
    $menu[] = ['conferencia', '/painel/conferencia', 'bi-clipboard-data', 'Conferência de leads'];
    $menu[] = ['aprovacoes', '/propostas/aprovacoes', 'bi-percent', 'Aprovação de descontos']; // Lote 2 (2.4)
    $menu[] = ['campanhas', '/campanhas', 'bi-megaphone', 'Campanhas'];
    $menu[] = ['conversoes', '/conversoes', 'bi-bullseye', 'Conversões'];
    $menu[] = ['equipes', '/equipes', 'bi-tools', 'Equipes de montagem']; // Lote 4 (4.2)
    $menu[] = ['usuarios', '/usuarios', 'bi-person-gear', 'Usuários'];
    $menu[] = ['configuracoes', '/configuracoes', 'bi-gear', 'Configurações'];
}
// Contadores do cabeçalho (atualizados pelo polling de /alertas a cada 30 s)
$alertas = Alertas::resumo();
$tarefasHoje = $alertas['tarefas_hoje'];
$semAtendimento = $alertas['sem_atendimento'];
$notificacoes = NotificacaoRepository::ultimas((int) Auth::id(), 10);
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
<?php View::partial('head', ['titulo' => $titulo ?? '', 'cssExtras' => $cssExtras ?? []]); ?>
</head>
<body class="app<?= !empty($classeBody) ? ' ' . h($classeBody) : '' ?>" data-base="<?= h(rtrim(url('/'), '/')) ?>" data-alertas-url="<?= h(url('/alertas')) ?>" data-fuso="<?= h(fuso_exibicao()->getName()) ?>"<?= !empty($pollingProprio) ? ' data-polling-proprio="1"' : '' ?><?= Acesso::ehGestor() ? ' data-gestor="1"' : '' /* só para a tela avisar antes; o servidor confere o perfil */ ?>>
<a class="visually-hidden-focusable" href="#conteudo">Pular para o conteúdo</a>

<aside class="offcanvas-lg offcanvas-start menu-lateral" tabindex="-1" id="menuLateral" aria-labelledby="menuLateralTitulo">
  <div class="offcanvas-header">
    <span class="offcanvas-title marca d-flex align-items-center gap-2" id="menuLateralTitulo"><img class="marca-simbolo" src="<?= h(asset('img/marca/simbolo-mh.webp')) ?>" alt="" width="40" height="40"><span class="marca-sistema">CRM</span><span class="visually-hidden">Mobi Hauss</span></span>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#menuLateral" aria-label="Fechar menu"></button>
  </div>
  <div class="offcanvas-body d-flex flex-column p-0">
    <a class="marca marca-bloco d-none d-lg-flex px-3 text-decoration-none" href="<?= h(url('/')) ?>" title="Mobi Hauss · Início">
      <img class="marca-simbolo" src="<?= h(asset('img/marca/simbolo-mh.webp')) ?>" alt="Mobi Hauss" width="40" height="40">
      <span class="marca-texto marca-sistema">CRM</span>
    </a>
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
    <a class="btn btn-icone position-relative" href="<?= h(url('/tarefas?aba=' . ($alertas['atrasadas'] ? 'atrasadas' : 'hoje'))) ?>" data-contador-link="tarefas" aria-label="Tarefas de hoje e atrasadas: <?= $tarefasHoje ?>" title="Tarefas de hoje e atrasadas">
      <i class="bi bi-calendar-check fs-5" aria-hidden="true"></i>
      <span class="badge rounded-pill <?= $alertas['atrasadas'] ? 'text-bg-danger' : ($tarefasHoje ? 'text-bg-primary' : 'text-bg-secondary') ?> contador" data-contador="tarefas" aria-hidden="true"><?= $tarefasHoje ?></span>
    </a>
    <a class="btn btn-icone position-relative" href="<?= h(url('/leads?alerta=sem_atendimento')) ?>" data-contador-link="sem_atendimento" aria-label="Leads sem atendimento: <?= $semAtendimento ?>" title="Leads sem atendimento">
      <i class="bi bi-chat-dots fs-5" aria-hidden="true"></i>
      <span class="badge rounded-pill <?= $semAtendimento ? 'text-bg-danger' : 'text-bg-secondary' ?> contador" data-contador="sem_atendimento" aria-hidden="true"><?= $semAtendimento ?></span>
    </a>
    <div class="dropdown" id="sino">
      <button class="btn btn-icone position-relative" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notificações: <?= (int) $alertas['notificacoes'] ?> não lidas" title="Notificações" data-sino data-lidas-url="<?= h(url('/notificacoes/lidas')) ?>">
        <i class="bi bi-bell fs-5" aria-hidden="true"></i>
        <span class="badge rounded-pill <?= $alertas['notificacoes'] ? 'text-bg-danger' : 'text-bg-secondary' ?> contador" data-contador="notificacoes" aria-hidden="true"><?= (int) $alertas['notificacoes'] ?></span>
      </button>
      <div class="dropdown-menu dropdown-menu-end lista-notificacoes p-0">
        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
          <span class="fw-semibold">Notificações</span>
          <div class="form-check form-switch m-0">
            <input class="form-check-input" type="checkbox" role="switch" id="somAlertas">
            <label class="form-check-label small" for="somAlertas">Som</label>
          </div>
        </div>
        <div data-lista-notificacoes>
        <?php if (!$notificacoes): ?>
        <p class="px-3 py-3 mb-0 small text-body-secondary">Nenhuma notificação.</p>
        <?php else: ?>
        <ul class="list-unstyled mb-0">
          <?php foreach ($notificacoes as $n): ?>
          <li><a class="dropdown-item text-wrap py-2<?= $n['lida_em'] === null ? ' fw-semibold' : '' ?>" href="<?= h($n['link'] ? url($n['link']) : '#') ?>" data-notificacao-id="<?= (int) $n['id'] ?>"<?= $n['lida_em'] === null ? ' data-nao-lida' : '' ?>>
            <span class="d-block small"><?= h($n['texto']) ?></span>
            <span class="d-block small text-body-secondary fw-normal"><?= h(Tempo::ha($n['criado_em'])) ?></span>
          </a></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        </div>
      </div>
    </div>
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
    <div class="alert alert-danger d-flex align-items-center gap-2 alerta-atendimento<?= $semAtendimento ? '' : ' d-none' ?>" role="alert" data-alerta-atendimento>
      <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
      <span class="flex-grow-1" data-alerta-texto><?= $semAtendimento ? h($semAtendimento . ($semAtendimento === 1 ? ' lead sem atendimento' : ' leads sem atendimento') . ' há mais de ' . Automacoes::minutosAlerta() . ' min.') : '' ?></span>
      <a class="btn btn-danger" href="<?= h(url('/leads?alerta=sem_atendimento')) ?>">Ver leads</a>
    </div>
    <?php View::partial('flash'); ?>
    <?= $conteudo ?>
  </main>
</div>

<?php if (empty($semBotaoLead) && $menuAtivo !== 'conversas'): /* Lote 1 (1.2): botão fixo de cadastro rápido no celular */ ?>
<a class="btn btn-primary btn-lead-rapido d-lg-none" href="<?= h(url('/leads/rapido')) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Lead</a>
<?php endif; ?>
<?php View::partial('nova_oportunidade'); ?>
<?php View::partial('tarefas_modais'); ?>
<?php View::partial('compromisso_modal'); ?>
<?php View::partial('scripts', ['usaSortable' => $usaSortable ?? false, 'usaChart' => $usaChart ?? false, 'areaLogada' => true, 'scriptsExtras' => $scriptsExtras ?? []]); ?>
</body>
</html>

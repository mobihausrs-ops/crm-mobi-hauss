<?php
// Roteador único do CRM. Todas as rotas amigáveis chegam aqui pelo .htaccess.
declare(strict_types=1);

define('PUBLIC_DIR', __DIR__);
require __DIR__ . '/caminho_app.php';
require APP_BOOT;

if (!Config::instalado()) {
    // Sistema ainda não instalado: manda para o instalador
    header('Location: install.php', true, 302);
    exit;
}

Sessao::iniciar();
$rota = Requisicao::caminho();
$r = new Roteador();

// ---- Rotas públicas (sem login) ----
$publicas = ['/login', '/esqueci-senha', '/redefinir-senha'];
$r->get('/login', [AuthController::class, 'loginForm']);
$r->post('/login', [AuthController::class, 'login']);
$r->get('/esqueci-senha', [AuthController::class, 'esqueciForm']);
$r->post('/esqueci-senha', [AuthController::class, 'esqueci']);
$r->get('/redefinir-senha', [AuthController::class, 'redefinirForm']);
$r->post('/redefinir-senha', [AuthController::class, 'redefinir']);

// ---- Rotas com login ----
$r->post('/sair', [AuthController::class, 'sair']);
$r->get('/', [PaginaController::class, 'inicio']);
$r->get('/conta/senha', [AuthController::class, 'senhaForm']);
$r->post('/conta/senha', [AuthController::class, 'trocarSenha']);

// Itens das etapas futuras: página "Em breve"
$r->get('/conversas', fn() => PaginaController::emBreve('conversas', 'Conversas', 'Etapa 4 (WhatsApp)'));
$r->get('/kanban', fn() => PaginaController::emBreve('kanban', 'Kanban', 'Etapa 2 (Contatos e funis)'));
$r->get('/leads', fn() => PaginaController::emBreve('leads', 'Leads', 'Etapa 2 (Contatos e funis)'));
$r->get('/tarefas', fn() => PaginaController::emBreve('tarefas', 'Tarefas', 'Etapa 3 (Tarefas e alertas)'));
$r->get('/painel/trafego', fn() => PaginaController::emBreve('trafego', 'Painel de tráfego', 'Etapa 7 (Painéis)'));
$r->get('/painel/atendimento', fn() => PaginaController::emBreve('atendimento', 'Painel de atendimento', 'Etapa 7 (Painéis)'));

// Configurações (só gestor; a checagem fica em cada ação)
$r->get('/configuracoes', [ConfiguracoesController::class, 'index']);
$r->post('/configuracoes/funis/salvar', [ConfiguracoesController::class, 'salvarFunil']);
$r->post('/configuracoes/etapas/salvar', [ConfiguracoesController::class, 'salvarEtapa']);
$r->post('/configuracoes/etapas/ordenar', [ConfiguracoesController::class, 'ordenarEtapas']);
$r->post('/configuracoes/listas/salvar', [ConfiguracoesController::class, 'salvarLista']);
$r->post('/configuracoes/listas/ordenar', [ConfiguracoesController::class, 'ordenarLista']);
$r->post('/configuracoes/horario/salvar', [ConfiguracoesController::class, 'salvarHorario']);
$r->post('/configuracoes/empresa/salvar', [ConfiguracoesController::class, 'salvarEmpresa']);

// Usuários (oculto no menu na v1)
$r->get('/usuarios', [UsuariosController::class, 'index']);
$r->get('/usuarios/novo', [UsuariosController::class, 'novo']);
$r->get('/usuarios/{id}/editar', [UsuariosController::class, 'editar']);
$r->post('/usuarios/salvar', [UsuariosController::class, 'salvar']);

if (!in_array($rota, $publicas, true)) {
    Auth::exigirLogin();
}
$r->despachar(Requisicao::metodo(), $rota);

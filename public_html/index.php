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

// Lote 3 (3.3): formulário do site, antes da sessão e do Roteador (sem login e sem CSRF; origem, isca e limite por IP)
if (Requisicao::caminho() === '/api/lead-site') {
    LeadSiteController::receber();
}

Sessao::iniciar();
$rota = Requisicao::caminho();
$r = new Roteador();

// ---- Rotas públicas (sem login) ----
$publicas = ['/login', '/esqueci-senha', '/redefinir-senha', '/proposta', '/proposta/responder', '/proposta/imagem', '/api/lead-site'];
$r->get('/login', [AuthController::class, 'loginForm']);
$r->post('/login', [AuthController::class, 'login']);
$r->get('/esqueci-senha', [AuthController::class, 'esqueciForm']);
$r->post('/esqueci-senha', [AuthController::class, 'esqueci']);
$r->get('/redefinir-senha', [AuthController::class, 'redefinirForm']);
$r->post('/redefinir-senha', [AuthController::class, 'redefinir']);
// Lote 2 (2.2): proposta pelo link do cliente (token no endereço; limite por IP e CSRF da sessão)
$r->get('/proposta', [PropostaPublicaController::class, 'ver']);
$r->post('/proposta/responder', [PropostaPublicaController::class, 'responder']);
$r->get('/proposta/imagem', [PropostaPublicaController::class, 'imagem']);

// ---- Rotas com login ----
$r->post('/sair', [AuthController::class, 'sair']);
$r->get('/', [PaginaController::class, 'inicio']);
$r->get('/conta/senha', [AuthController::class, 'senhaForm']);
$r->post('/conta/senha', [AuthController::class, 'trocarSenha']);

// Etapa 2: contatos, oportunidades, Kanban e leads
$r->get('/contatos', [ContatosController::class, 'index']);
$r->get('/contatos/novo', [ContatosController::class, 'novo']);
$r->get('/contatos/buscar', [ContatosController::class, 'buscar']);
$r->get('/contatos/{id}', [ContatosController::class, 'ver']);
$r->post('/contatos/salvar', [ContatosController::class, 'salvar']);
$r->post('/contatos/mesclar', [ContatosController::class, 'mesclar']);
$r->post('/contatos/{id}/excluir-lgpd', [ContatosController::class, 'excluirLgpd']);
$r->post('/oportunidades/criar', [OportunidadesController::class, 'criar']);
$r->get('/oportunidades/buscar', [TarefasController::class, 'buscarOportunidades']);
$r->get('/oportunidades/{id}', [OportunidadesController::class, 'ficha']);
$r->post('/oportunidades/{id}/dados', [OportunidadesController::class, 'salvarDados']);
$r->post('/oportunidades/{id}/qualificacao', [OportunidadesController::class, 'salvarQualificacao']);
$r->post('/oportunidades/{id}/mover', [OportunidadesController::class, 'mover']);
$r->post('/oportunidades/{id}/ambientes/salvar', [OportunidadesController::class, 'salvarAmbiente']);
$r->post('/oportunidades/{id}/ambientes/apagar', [OportunidadesController::class, 'apagarAmbiente']);
$r->post('/oportunidades/{id}/propostas/salvar', [PropostasController::class, 'salvar']); // Lote 2: desconto, condições, ambientes
$r->get('/oportunidades/{id}/propostas/{id}/arquivo', [OportunidadesController::class, 'arquivoProposta']);
$r->post('/oportunidades/{id}/anotacoes', [OportunidadesController::class, 'anotar']);
$r->get('/kanban', [KanbanController::class, 'index']);
$r->get('/kanban/atualizacoes', [KanbanController::class, 'atualizacoes']);
$r->get('/leads', [LeadsController::class, 'index']);
$r->get('/leads/rapido', [LeadRapidoController::class, 'form']);
$r->post('/leads/rapido', [LeadRapidoController::class, 'salvar']);
$r->get('/leads/exportar', [LeadsController::class, 'csv']);
$r->get('/leads/finalizados', [LeadsController::class, 'finalizados']);
$r->get('/tarefas', [TarefasController::class, 'index']);
$r->post('/tarefas/salvar', [TarefasController::class, 'salvar']);
$r->post('/tarefas/{id}/concluir', [TarefasController::class, 'concluir']);
$r->post('/tarefas/{id}/reabrir', [TarefasController::class, 'reabrir']);
$r->get('/alertas', [TarefasController::class, 'alertas']);
$r->post('/notificacoes/lidas', [TarefasController::class, 'marcarNotificacoesLidas']);

// Etapa 4: caixa de entrada do WhatsApp (o webhook fica em public_html/webhooks/whatsapp.php)
$r->get('/conversas', [ConversasController::class, 'index']);
$r->get('/conversas/lista', [ConversasController::class, 'lista']);
$r->get('/conversas/templates', [ConversasController::class, 'templates']);
$r->get('/conversas/midia/{id}', [ConversasController::class, 'midia']);
$r->get('/conversas/{id}', [ConversasController::class, 'ver']);
$r->get('/conversas/{id}/mensagens', [ConversasController::class, 'antigas']);
$r->post('/conversas/{id}/enviar', [ConversasController::class, 'enviar']);
$r->post('/conversas/{id}/template', [ConversasController::class, 'enviarTemplate']);
$r->post('/conversas/{id}/encerrar', [ConversasController::class, 'encerrar']);
$r->post('/conversas/{id}/reabrir', [ConversasController::class, 'reabrir']);
$r->post('/conversas/{id}/nao-lead', [ConversasController::class, 'naoLead']);
$r->post('/conversas/{id}/e-lead', [ConversasController::class, 'eLead']);
$r->get('/api/novidades', [ConversasController::class, 'novidades']);
$r->post('/oportunidades/{id}/atribuicao', [OportunidadesController::class, 'corrigirAtribuicao']);

// Etapa 5: Meta Marketing API (só gestor; a checagem fica em cada ação)
$r->get('/campanhas', [CampanhasController::class, 'index']);
$r->post('/campanhas/salvar', [CampanhasController::class, 'salvar']);
$r->post('/campanhas/sincronizar', [CampanhasController::class, 'sincronizar']);
$r->post('/campanhas/carga/iniciar', [CampanhasController::class, 'cargaIniciar']);
$r->post('/campanhas/carga/lote', [CampanhasController::class, 'cargaLote']);
$r->post('/campanhas/carga/cancelar', [CampanhasController::class, 'cargaCancelar']);

// Etapa 6: API de Conversões (só gestor; a checagem fica em cada ação). Nenhuma rota chama a Meta: o cron envia.
$r->get('/conversoes', [ConversoesController::class, 'index']);
$r->post('/conversoes/teste', [ConversoesController::class, 'salvarTeste']);
$r->post('/conversoes/{id}/reenviar', [ConversoesController::class, 'reenviar']);

// Etapa 7: painéis (gestor e vendedor; o vendedor vê só o próprio escopo e nunca investimento, custos ou ROAS)
$r->get('/painel/trafego', [PaineisController::class, 'trafego']);
$r->get('/painel/trafego/csv', [PaineisController::class, 'csvTrafego']);
$r->get('/painel/atendimento', [PaineisController::class, 'atendimento']);
$r->get('/painel/atendimento/csv', [PaineisController::class, 'csvAtendimento']);

// Etapa 9: agenda, pedidos (pós-venda), assistência técnica, painel de pós-venda e troca de vendedor
$r->get('/agenda', [AgendaController::class, 'index']);
$r->post('/agenda/salvar', [AgendaController::class, 'salvar']);
$r->post('/agenda/{id}/status', [AgendaController::class, 'status']);
$r->get('/pedidos', [PedidosController::class, 'index']);
$r->get('/pedidos/{id}', [PedidosController::class, 'ver']);
$r->post('/pedidos/{id}/salvar', [PedidosController::class, 'salvar']);
$r->post('/pedidos/{id}/status', [PedidosController::class, 'status']);
$r->post('/pedidos/{id}/pos-montagem', [PedidosController::class, 'posMontagem']);
$r->post('/pedidos/{id}/assistencias', [PedidosController::class, 'abrirAssistencia']);
$r->post('/assistencias/{id}/resolver', [PedidosController::class, 'resolverAssistencia']);
$r->post('/assistencias/{id}/reabrir', [PedidosController::class, 'reabrirAssistencia']);
$r->post('/oportunidades/{id}/pedido', [PedidosController::class, 'criar']);
$r->post('/oportunidades/{id}/vendedor', [OportunidadesController::class, 'trocarVendedor']);
$r->post('/oportunidades/{id}/reabrir-venda', [OportunidadesController::class, 'reabrirVenda']);
$r->get('/painel/posvenda', [PaineisController::class, 'posvenda']);

// Lote 1 (v1.1.0): conferência diária de leads (só gestor) e padrões de venda
$r->get('/painel/conferencia', [ConferenciaController::class, 'index']);
$r->post('/configuracoes/vendas/salvar', [PadroesVendaController::class, 'salvar']);

// Lote 2 (v1.2.0): proposta com a marca (2.1), link do cliente (2.2), leads mornos (2.3) e aprovação de desconto (2.4)
$r->get('/oportunidades/{id}/propostas/{id}', [PropostasController::class, 'ver']);
$r->get('/oportunidades/{id}/propostas/{id}/imprimir', [PropostasController::class, 'imprimir']);
$r->get('/oportunidades/{id}/propostas/{id}/imagens/{id}', [PropostasController::class, 'imagem']);
$r->post('/oportunidades/{id}/propostas/{id}/imagens', [PropostasController::class, 'enviarImagens']);
$r->post('/oportunidades/{id}/propostas/{id}/imagens/apagar', [PropostasController::class, 'apagarImagem']);
$r->post('/oportunidades/{id}/propostas/{id}/link', [PropostasController::class, 'gerarLink']);
$r->post('/oportunidades/{id}/propostas/{id}/situacao', [PropostasController::class, 'situacao']);
$r->post('/oportunidades/{id}/propostas/{id}/aprovar', [PropostasController::class, 'aprovar']);
$r->post('/oportunidades/{id}/propostas/{id}/recusar', [PropostasController::class, 'recusar']);
$r->get('/propostas/aprovacoes', [PropostasController::class, 'aprovacoes']);
$r->get('/leads/mornos', [LeadsMornosController::class, 'index']);

// Lote 3 (v1.3.0): financeiro do pedido (3.1), comissões (3.2) e painel financeiro (3.5). O formulário do site (3.3)
// é tratado no topo deste arquivo; o webhook do Lead Ads (3.4) fica em public_html/webhooks/leadads.php.
$r->get('/financeiro', [FinanceiroController::class, 'index']);
$r->post('/pedidos/{id}/financeiro/plano', [FinanceiroController::class, 'plano']);
$r->post('/pedidos/{id}/financeiro/receber', [FinanceiroController::class, 'receber']);
$r->post('/pedidos/{id}/financeiro/estornar', [FinanceiroController::class, 'estornar']);
$r->get('/comissoes', [FinanceiroController::class, 'comissoes']);
$r->post('/comissoes/pagar', [FinanceiroController::class, 'pagar']);
$r->get('/painel/financeiro', [FinanceiroController::class, 'painel']);
// Relatórios para apresentar (28/12/2026): gestão (só gestor) e painel comercial (no escopo de cada perfil)
$r->get('/relatorios/gestao', [RelatoriosController::class, 'gestao']);
$r->get('/relatorios/comercial', [RelatoriosController::class, 'comercial']);

// Lote 4 (v1.4.0): ficha de medição (4.1), equipes de montagem (4.2), tela do montador e termo de entrega (4.3) e custo
// da assistência (4.4). O perfil montador só usa as rotas /montagem (lista em AcessoMontador, chamada pelo exigirLogin).
$r->post('/medicoes/criar', [MedicoesController::class, 'criar']);
$r->get('/medicoes/{id}', [MedicoesController::class, 'ver']);
$r->post('/medicoes/{id}/salvar', [MedicoesController::class, 'salvar']);
$r->post('/medicoes/{id}/ambientes/salvar', [MedicoesController::class, 'salvarAmbiente']);
$r->post('/medicoes/{id}/ambientes/{id}/apagar', [MedicoesController::class, 'apagarAmbiente']);
$r->post('/medicoes/{id}/ambientes/{id}/fotos', [MedicoesController::class, 'enviarFotos']);
$r->get('/medicoes/{id}/fotos/{id}', [MedicoesController::class, 'foto']);
$r->post('/medicoes/{id}/fotos/{id}/apagar', [MedicoesController::class, 'apagarFoto']);
$r->get('/equipes', [EquipesController::class, 'index']);
$r->post('/equipes/salvar', [EquipesController::class, 'salvar']);
$r->post('/equipes/{id}/membros', [EquipesController::class, 'adicionarMembro']);
$r->post('/equipes/membros/{id}/apagar', [EquipesController::class, 'removerMembro']);
$r->post('/equipes/checklist', [EquipesController::class, 'salvarChecklist']);
$r->post('/agenda/{id}/equipe', [EquipesController::class, 'atribuir']);
$r->get('/montagem', [MontagemController::class, 'hoje']);
$r->get('/montagem/{id}', [MontagemController::class, 'ver']);
$r->post('/montagem/{id}/checklist', [MontagemController::class, 'checklist']);
$r->post('/montagem/{id}/fotos', [MontagemController::class, 'fotos']);
$r->post('/montagem/{id}/fotos/apagar', [MontagemController::class, 'apagarFoto']);
$r->get('/montagem/{id}/fotos/{id}', [MontagemController::class, 'foto']);
$r->post('/montagem/{id}/concluir', [MontagemController::class, 'concluir']);
$r->get('/montagem/{id}/termo', [MontagemController::class, 'termo']);
$r->post('/assistencias/{id}/custos', [AssistenciaCustosController::class, 'salvar']);

// Configurações (só gestor; a checagem fica em cada ação)
$r->get('/configuracoes', [ConfiguracoesController::class, 'index']);
$r->post('/configuracoes/funis/salvar', [ConfiguracoesController::class, 'salvarFunil']);
$r->post('/configuracoes/etapas/salvar', [ConfiguracoesController::class, 'salvarEtapa']);
$r->post('/configuracoes/etapas/ordenar', [ConfiguracoesController::class, 'ordenarEtapas']);
$r->post('/configuracoes/listas/salvar', [ConfiguracoesController::class, 'salvarLista']);
$r->post('/configuracoes/listas/ordenar', [ConfiguracoesController::class, 'ordenarLista']);
$r->post('/configuracoes/horario/salvar', [ConfiguracoesController::class, 'salvarHorario']);
$r->post('/configuracoes/empresa/salvar', [ConfiguracoesController::class, 'salvarEmpresa']);
$r->post('/configuracoes/automacoes/salvar', [ConfiguracoesController::class, 'salvarAutomacoes']);
$r->post('/configuracoes/whatsapp/salvar', [WhatsappConfigController::class, 'salvar']);
$r->post('/configuracoes/whatsapp/verify-token', [WhatsappConfigController::class, 'gerarVerifyToken']);
$r->post('/configuracoes/whatsapp/status', [WhatsappConfigController::class, 'status']);
$r->post('/configuracoes/whatsapp/testar-envio', [WhatsappConfigController::class, 'testarEnvio']);
$r->post('/configuracoes/whatsapp/coexistencia', [WhatsappConfigController::class, 'coexistencia']);
$r->post('/configuracoes/whatsapp/reprocessar', [WhatsappConfigController::class, 'reprocessarErros']);
$r->post('/configuracoes/whatsapp/respostas/salvar', [WhatsappConfigController::class, 'salvarResposta']);
$r->post('/configuracoes/whatsapp/respostas/{id}/apagar', [WhatsappConfigController::class, 'apagarResposta']);
$r->post('/configuracoes/meta/salvar', [MetaAdsConfigController::class, 'salvar']);
$r->post('/configuracoes/meta/testar', [MetaAdsConfigController::class, 'testar']);
$r->post('/configuracoes/conversoes/salvar', [ConversoesController::class, 'salvarConfig']);
$r->post('/configuracoes/metas/salvar', [PaineisController::class, 'salvarMeta']);
$r->post('/configuracoes/metas/apagar', [PaineisController::class, 'apagarMeta']);
$r->post('/configuracoes/paineis/salvar', [PaineisController::class, 'salvarConfig']);
$r->post('/configuracoes/posvenda/salvar', [ConfiguracoesController::class, 'salvarPosVenda']);

// Usuários (oculto no menu na v1)
$r->get('/usuarios', [UsuariosController::class, 'index']);
$r->get('/usuarios/novo', [UsuariosController::class, 'novo']);
$r->get('/usuarios/{id}/editar', [UsuariosController::class, 'editar']);
$r->post('/usuarios/salvar', [UsuariosController::class, 'salvar']);

if (!in_array($rota, $publicas, true)) {
    Auth::exigirLogin();
}
$r->despachar(Requisicao::metodo(), $rota);

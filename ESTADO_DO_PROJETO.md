# ESTADO DO PROJETO — CRM Mobi Hauss

Atualizado ao fim da **Etapa 4 (WhatsApp Cloud API com Coexistência)**, em 07/12/2026, com as correções da revisão e dos testes em 08/12/2026. Este arquivo é o único contexto que a próxima etapa recebe.

## Stack e regras fixas
- PHP 8.1+ (testado em 8.3), sem framework e sem Composer; MySQL/MariaDB InnoDB utf8mb4; PDO com prepared statements.
- Front: HTML + Bootstrap 5.3.9 + Bootstrap Icons 1.13.2 + JavaScript puro; SortableJS 1.15.7. Tudo via CDN jsDelivr com SRI. Sem Node e sem build.
- Hospedagem: Hostinger Business (LiteSpeed). Subdomínio crm.mobihauss.com.br; cópia de testes crm-teste.mobihauss.com.br com banco separado.
- Datas gravadas em UTC (a conexão PDO roda `SET time_zone = '+00:00'`). A exibição usa `data_br()` no fuso configurado (padrão America/Sao_Paulo).
- Segredos só em `app/config.php`, que o instalador gera e que nunca vai para o Git.

## Estrutura de pastas
- `public_html/`: raiz web
  - `index.php`: roteador
  - `install.php`
  - `caminho_app.php`: define onde fica `app/`
  - `.htaccess`
  - `robots.txt`
  - `assets/css/app.css`, `assets/js/app.js` (geral) e `assets/js/oportunidades.js` (máscara de WhatsApp, ViaCEP, modal Nova oportunidade, Kanban, ficha, formulários por fetch; carregado só na área logada)
- `app/`: fora da pasta pública
  - `bootstrap.php`
  - `config.php`: gerado pelo instalador
  - `config.exemplo.php`
  - `src/Core`, `src/Repository`, `src/Service`, `src/Controller`
  - `views/`
  - `cron/`
  - `migrations/`
  - `storage/`: logs, sessões, cache, `instalado.lock`
- O autoload procura a classe em `src/Core`, `src/Repository`, `src/Service` e `src/Controller`, por esta ordem. Não há namespaces.

## Classes criadas
- **Core:**
  - Config, Db (PDO singleton: `q`, `linha`, `todas`, `valor`, `transacao`)
  - Sessao (cookie HttpOnly, Secure e SameSite=Lax; expira com 8 h sem uso)
  - Auth: login, logout, "lembrar de mim" com seletor e validador que giram a cada uso, bloqueio de 15 min após 5 erros, troca de senha que derruba as outras sessões
  - Csrf (campo `_csrf` ou cabeçalho `X-CSRF-Token`), LimiteTentativas (por hash do IP); desde a Etapa 2 o login certo zera a contagem do IP (loja com vários vendedores no mesmo IP)
  - Acesso, View (layout + partials), Flash, Log, Auditoria
  - Senha (regras: 8+ caracteres, maiúscula, minúscula e número)
  - Requisicao, Resposta (cabeçalhos de segurança e CSP com nonce, sem `unsafe-inline`), Roteador
  - `helpers.php`: `h`, `url`, `asset`, `data_br`, `moeda`, `redirecionar`, `post_texto`, `post_int`, `post_bool`, `cookie_seguro`, `cdn_base`, `encerrar_resposta`
- **Filtro central de acesso (`Acesso`):**
  - `Acesso::escopoLeads('o')`, `escopoConversas('c')` e `escopoTarefas('t')` devolvem `[sqlWhere, params]`.
  - Conversas (desde 08/12/2026): com oportunidade, o vendedor só vê se for o vendedor da oportunidade (`oportunidades.vendedor_id`); `conversas.atribuida_a` vale só para conversa sem oportunidade. Se o lead mudar de vendedor, o anterior perde leitura e envio na hora.
  - O gestor vê tudo; o vendedor vê só os registros com o próprio ID.
  - `Acesso::podeVerFinanceiro()` libera investimento, custo por venda e ROAS só para o gestor.
  - `Acesso::exigirGestor()` responde 403 em HTML ou em JSON.
- **Repository:** UsuarioRepository, LembrarRepository, SenhaTokenRepository, ConfiguracaoRepository, FunilRepository, EtapaRepository, ListaRepository.
- **Service:**
  - Mailer: SMTP por socket na porta 465 (SSL) ou 587 (STARTTLS). Também tem os modos `mail` e `log`; o `log` grava em `storage/logs/emails.log` e serve só para teste.
  - Migrador: aplica migrations, respeitando aspas e comentários, com trava `GET_LOCK`.
  - FunilService: cria funil com as etapas padrão; regras para desativar funil e etapa.
- **Controller:** AuthController, PaginaController, ConfiguracoesController, UsuariosController.

### Criado na Etapa 2
- **Core:**
  - Telefone: `normalizar()` para E.164 (+55), `variante()` (com/sem o 9º dígito), `chave()` (a mesma para as duas variantes), `travar()`/`destravar()` (GET_LOCK pelo número, evita contato duplicado quando dois cadastros chegam juntos), `formatar()`, `linkWhatsapp()`.
  - Periodo (datas locais → intervalo UTC), Tempo (`decorrido`, `ha`), ErroValidacao (mensagem + lista `exige` de campos), Retorno (mesma ação responde JSON para fetch ou redireciona com aviso).
  - Log mascara telefones, e-mails e o valor de "Duplicate entry" antes de gravar.
  - `bootstrap.php` descarta parâmetros de URL em forma de lista (`?q[]=`).
- **Repository:** ContatoRepository, OportunidadeRepository (filtros com escopo, cartões do Kanban, totais por etapa, alterados desde, lista de leads, finalizados do mês), AmbienteRepository, PropostaRepository, AnotacaoRepository (linha do tempo = anotações + mudanças de etapa, em ordem cronológica).
- **Service:**
  - OportunidadeService: `criar` (deduplicação por WhatsApp; entra na 1ª etapa aberta; vendedor = usuário logado), `moverEtapa` (todas as regras por tipo e marcadores, transação com `SELECT ... FOR UPDATE` que recusa se outra pessoa mudou a etapa no meio), `salvarDados`, `recalcularVenda`, `sincronizarOrcamento`, `funilSugeridoPorLinha`, `valor()` (aceita 1.234,56 / 1234,56 / 1234.56 e recusa o resto).
  - ContatoService: `salvar` (deduplicação nas duas variantes, inclusive contatos mesclados), `mesclar`, `excluirLgpd`.
  - Propostas: upload de PDF (finfo + assinatura %PDF-, até 10 MB ou o limite do PHP, nome aleatório em `app/storage/propostas/AAAA/MM/`), `limiteTexto()`, `apagarArquivo()`.
  - Eventos: `aoMudarEtapa($oportunidade, $de, $para)` vazio, chamado depois de cada mudança e na criação. **A Etapa 6 usa este gancho.**
- **Controller:** ContatosController, OportunidadesController, KanbanController, LeadsController.
- **Regras de negócio implementadas (nenhuma usa o nome da etapa):**
  - Etapa com `exige_valor_orcamento`: pede o valor e cria a próxima versão de proposta como enviada (grava `orcamento_enviado_em`).
  - Tipo ganho: data da venda (até hoje) e valor da venda obrigatórios; com ambientes, o valor é a soma deles; marcador `venda_presencial`.
  - Tipo perdido / nao_qualificado: motivo da lista certa obrigatório e texto se o motivo for "Outro"; não qualificado grava qualificado = 0.
  - Tipo cancelado: só vindo de ganho; data (entre a venda e hoje) e motivo obrigatórios; `cancelado_em` = meio-dia local.
  - Etapa aberta com `exige_motivo`: pede o texto do motivo.
  - Qualificado = 1 ao entrar em etapa com `marca_qualificado` ou de ordem maior (aberta ou ganho), nos dois funis.
  - Sair de venda desfaz os dados da venda; sair de perdido/não qualificado limpa os motivos.
  - Toda mudança grava `historico_etapas`, `etapa_alterada_em` e auditoria.
  - Selo "Sem resposta há X" = etapa aberta e `primeira_resposta_em` vazio, contado de `primeira_mensagem_em` ou `criado_em` (o cálculo real vem na Etapa 4).
  - Contato mesclado vira apelido (`excluido_em` + `contato_mesclado_em_id`): o número dele continua achando o contato principal.
  - LGPD: apaga contato, apelidos, oportunidades, anotações, propostas e PDFs, ambientes, histórico, conversas, mensagens e toques; apaga a auditoria dessas entidades e registra só `exclusao_lgpd` com ID e data.

### Criado na Etapa 3
- **Core:** Expediente (`somarMinutos($inicioUtc, $min)` conta só o horário comercial de Configurações > Horário comercial; `aberto()`).
- **Repository:**
  - TarefaRepository: tipos (follow_up, ligacao, visita, medicao, envio_projeto, outro), abas (atrasadas, hoje, semana, concluidas) com escopo, `criarAutomatica` (não duplica: chave única `chave_automacao`), `cancelarAutomaticas`, `cancelarFollowupsManuais`.
  - NotificacaoRepository: notificações do sino (chave única), `marcarLidas($usuario, $ids)` marca só os IDs exibidos, limpeza das lidas há 90 dias.
- **Service:**
  - Automacoes: todas as regras, idempotentes (rodar o cron duas vezes não duplica nada). `executar()` (cron), `aoAtualizarOportunidade($id)` (chamado ao mover etapa e salvar proposta), `tarefaDoFollowup($anotacaoId)`, `listarSemAtendimento()`, `listarParadas()`, `resumoDiario()`.
  - Alertas: números do cabeçalho, do Início e do polling (sempre no escopo do usuário).
  - Eventos: `aoMudarEtapa` agora roda as automações e marca a primeira resposta; novo `aoSalvarProposta`.
- **Controller:** TarefasController (tela, salvar, concluir, reabrir, alertas, notificações, busca de oportunidade); ConfiguracoesController ganhou a aba Automações e o campo "Alerta de parada (dias)" na etapa.
- **Telas:** Tarefas (abas, filtro por tipo, criar/editar/concluir/reabrir, botão WhatsApp), aba Tarefas na ficha, botão de nova tarefa e indicador de tarefas pendentes no cartão do Kanban, atalho "Follow-up concluído" (registrar anotação e/ou agendar o próximo), contadores e sino no cabeçalho (polling de 30 s), faixa vermelha de leads sem atendimento, som opcional, cartões do Início com links, filtro `/leads?alerta=sem_atendimento|parada`.
- **Regras implementadas (documento da Etapa 3):**
  - Orçamento enviado → follow-ups em +1, +3, +7 e +15 dias (configurável), às 9h do horário da loja. Nova versão de orçamento reinicia a série.
  - Ganho ou perdido (e não qualificado/cancelado) → cancela os follow-ups pendentes: automáticos, os criados por anotação e as tarefas manuais do tipo follow-up. Visita, medição e outras continuam.
  - Venda fechada → tarefa "Oferecer outro ambiente (recompra)" em +180 dias às 9h; cancelada se a venda for desfeita.
  - Anotação com "próximo follow-up" → tarefa (chave `anot:{id}`).
  - Proposta vencendo em 2 dias → "Renovar ou fechar proposta"; cancelada quando a proposta deixa de estar enviada.
  - Prazo do imóvel a 30 dias → "Retomar contato".
  - Oportunidade parada há 5 dias (ou o prazo da etapa) → notificação ao vendedor e aos gestores.
  - Lead sem resposta em 10 min de expediente → alerta (contador, faixa, som, notificação). Aos 30 min de expediente → e-mail aos gestores, um por execução com todos os leads, uma vez por lead, só do que venceu nas últimas 24 h.
  - **Primeira resposta:** sem conversa no WhatsApp, anotação registrada na ficha ou mudança de etapa (a observação digitada ao criar o lead não conta). Com conversa (Etapa 4), só conta a resposta na conversa, pelo CRM ou pelo celular.
  - Resumo diário por e-mail aos gestores às 7h30 (configurável), entre o horário e 2 h depois; se o envio falhar, o próximo cron tenta de novo.

### Criado na Etapa 4 (WhatsApp Cloud API com Coexistência)
- **Core:** `Expediente::minutosEntre($inicioUtc, $fimUtc)` (minutos dentro do horário comercial); helper `texto_normalizado()` (minúsculas, sem acento e pontuação, usado na frase inicial do anúncio).
- **Service:**
  - WhatsappConfig: leitura das configurações (IDs no banco; token, app secret e `graph_base` só em `app/config.php`).
  - GraphApi: cliente cURL da Graph API (versão no banco, padrão v27.0), `chamar`, `chamarUrl` (paginação, mesma origem), `baixar` e `destinoMidia` (o token só vai por https para hosts da Meta: sufixos fbsbx.com, whatsapp.net, facebook.com e fbcdn.net, porta 443, com IP público conferido e fixado no curl; recusa IP privado, loopback, IP literal e credencial na URL; exceção: a mesma origem do `graph_base` configurado, usada pelo simulador local), `traduzir` (erros 131047, 131026, 131051, 130429, 131056, 131049, 131052, 131053, 132001, 190, 4, 80007 em português).
  - WhatsappWebhook: verificação do GET, assinatura `X-Hub-Signature-256` (HMAC sha256 com `hash_equals`), limite de 3 MB, JSON com mais de 64 níveis recusado com 400 já no recebimento, fila em `webhook_log` (processado 0/1/2, até 5 tentativas, trava por `processando_desde`), `reprocessarErros()` (botão do gestor), `registrarRecusa()` (POST sem assinatura ou com assinatura errada: no máximo 1 linha de log por IP por minuto, mais 1 linha de resumo por minuto, contador em `storage/cache/webhook_recusas.json`), limpeza dos processados com mais de 30 dias.
  - WhatsappProcessador: mensagens do cliente, ecos do celular (`smb_message_echoes`), histórico (`history`), `smb_app_state_sync`, `account_update` e status. Cria/acha contato (número, variante do 9º dígito, BSUID), conversa (uma por número) e oportunidade (funil sugerido, 1ª etapa, vendedor vazio, origem "Meta Ads (WhatsApp)" com fallback "Outro"); atribuição por referral (`ctwa_clid`, anúncio) ou pela frase inicial; janela de 24 h, entrada gratuita (FEP), "sem resposta", primeira resposta, follow-ups e mensagens fora do horário. Tudo sob trava e transação; idempotente pelo `wamid` único. **Desde 08/12/2026:** cada mensagem, status, eco, thread do histórico e contato do state sync é processado isolado (um erro não impede os outros; a falha vai para `webhook_log.erro` só com a posição e o tipo do item, sem wamid nem número; a nova tentativa pula o que já entrou); automações e mídia rodam sempre no fim (finally), com no máximo 1 download de mídia por processamento (o resto fica com o cron); `wa_id` só é aceito com 8 a 15 dígitos e o BSUID só com letras, números, ponto, hífen e sublinhado (item inválido é ignorado e registrado); travas sempre na mesma ordem: BSUID primeiro (quando há `user_id`) e número depois; referral sem `source_id` e sem `ctwa_clid` é tratado como ausente.
  - WhatsappMidia: download e conferência com finfo (imagem 5 MB, áudio/vídeo 16 MB, documento 100 MB, figurinha 500 KB), arquivos em `app/storage/midia/AAAA/MM/{hash}.{ext}`, upload para `/media`, entrega autenticada com `Content-Security-Policy: sandbox`, `nosniff` e Range; cron de novas tentativas, expiração (7 dias), retenção de perdidos/não qualificados (padrão 180 dias) e aviso de espaço aos gestores.
  - WhatsappEnvio: texto, mídia e template; janela fechada bloqueia texto livre; regra de custo com confirmação; cache de 1 h dos templates aprovados; `usoCotaMes()` em duas contagens por índice (`idx_msg_cota` e `idx_msg_pricing`) com cache de 60 s em `storage/cache/whatsapp_cota.json` (apagado a cada envio pelo CRM); `respostaAbreEntradaGratuita()`; `expirarEnviando()` (cron).
  - WhatsappMidia: o nome do arquivo baixado e servido usa a extensão do tipo real detectado ("fatura.exe" que é texto vira "fatura.txt").
- **Repository:** ConversaRepository (lista com filtros todas/sem resposta/minhas/encerradas, busca, mensagens paginadas, novidades desde o cursor; tudo com `Acesso::escopoConversas`).
- **Controller:** ConversasController (caixa de entrada, envio, templates, mídia, encerrar/reabrir, "Não é lead"/desfazer, polling com cursor de 5 s de margem); WhatsappConfigController (aba WhatsApp das Configurações, só gestor); `OportunidadesController::corrigirAtribuicao`.
- **Telas:**
  - Caixa de entrada `/conversas`: lista + conversa + painel do lead (3 colunas no computador; no celular, lista e conversa em telas separadas e painel sobreposto). Bolhas com status (enviando, enviada, entregue, lida, reproduzida, falhou), mídia, separadores por dia, mensagens editadas/apagadas, "Celular" quando a resposta saiu do app, contador da janela, selo de entrada gratuita e de custo, respostas rápidas com "/", emojis, anexos, templates (só quando ligados).
  - Configurações > WhatsApp: IDs, versão da API, verify token (gerar), teste de conexão, envio de teste, situação da fila (com o último erro e o botão **Reprocessar erros**, que devolve à fila os avisos que esgotaram as 5 tentativas; o que já entrou não duplica), regra do histórico e quantas conversas foram ignoradas, templates ligados/desligados, cota grátis mensal, retenção de mídia, alerta de espaço, respostas rápidas.
  - Ficha: aba "Conversa" com as últimas 8 mensagens e link para a conversa; oportunidade antiga (ex.: perdida) cuja conversa hoje está ligada a outra oportunidade do contato mostra "Ver conversa do contato" (só se o usuário enxerga a conversa); botão "Abrir conversa" (no lugar de "Abrir no WhatsApp" quando existe conversa) na ficha, no contato e na tarefa; "Corrigir atribuição" (só gestor) na seção Origem do anúncio.
- **Regras implementadas:**
  - **Janela de 24 h:** aberta pela última mensagem do cliente (`janela_expira_em`). Ecos do celular, reações e mensagens de histórico não abrem nem renovam a janela. Fora da janela o CRM bloqueia texto livre (tela e servidor) e mostra "Janela fechada: responda pelo celular" ou template, se ligado.
  - **Entrada gratuita (FEP, 7 dias pela regra atual da Meta; o documento antigo dizia 72 h; guardada em `janela_entrada_expira_em`):** aberta quando a empresa responde pelo CRM em até 24 h depois de um clique em anúncio (`referral_em`), ou pelo `conversation.expiration_timestamp` dos status, quando vier.
  - **Custo:** uma mensagem é tratada como cobrada quando não há entrada gratuita ativa, NÃO é a resposta pelo CRM em até 24 h do clique no anúncio (`referral_em` + 24 h: essa resposta é grátis e abre a janela de 7 dias; vale também para a faixa "Próxima resposta") E a cota mensal de mensagens de serviço já foi usada (padrão 1000, mês do calendário local; conta as mensagens de serviço do CRM no mês e as marcadas `pricing.type = regular` pelos status; não conta as marcadas `free_entry_point`). Template conta sempre como cobrado. Antes de enviar algo cobrado, o servidor devolve `{confirmar: true, aviso}` e a tela mostra "Esta mensagem será cobrada pela Meta. Prefira responder pelo celular." com "Enviar mesmo assim" ou "Cancelar". É uma estimativa: quem cobra é a Meta. Regra de custo e encerrar com alerta mantido confirmadas pela usuária em 08/12/2026.
  - **Sem resposta:** `conversas.aguardando_desde` guarda a mensagem do cliente mais antiga sem resposta; qualquer resposta (CRM ou celular) zera. **Regra F (08/12/2026):** encerrar a conversa NÃO zera: o alerta "Lead sem atendimento", o selo do Kanban e o filtro "Sem resposta" continuam até alguém responder; a tela pede confirmação ao encerrar com cliente esperando. O alerta de 10/30 min e o selo do Kanban usam esse campo (uma chave de alerta por mensagem). Leads sem conversa seguem a regra da Etapa 3.
  - **Primeira resposta:** `primeira_resposta_em`, `primeira_resposta_origem` (crm/celular/anotacao/etapa), `primeira_resposta_usuario_id` e `primeira_resposta_min` (minutos de expediente). Follow-up conta quando a empresa manda de novo depois de 1 h sem resposta do cliente.
  - **Status:** nunca regridem (lida não volta para entregue); "falhou" só vale se a mensagem não passou de enviada; histórico em `mensagem_status` (único por wamid + status).
  - **Atribuição manual:** gestor informa o ID do anúncio (conjunto e campanha vêm do cadastro, se existir) ou só a campanha; grava `atribuicao_tipo = manual` e auditoria.
  - **LGPD:** `ContatoService::excluirLgpd` apaga também os arquivos de mídia, `mensagem_status` e as linhas do `webhook_log` com o número (e variantes) ou o BSUID.
  - **Logs:** nunca gravam telefone nem conteúdo de mensagem (Log mascara dígitos).
  - **Mensagem presa em "enviando"** (queda no meio do envio): o cron marca como "falhou" depois de 10 min, com "Envio não confirmado pela Meta (tempo esgotado). Confira no celular antes de enviar de novo."
  - **Troca de vendedor:** `OportunidadeRepository::atualizar` com `vendedor_id` chama `aoTrocarVendedor`, que copia o novo vendedor (ou vazio) para `conversas.atribuida_a` e grava a auditoria `conversa_reatribuida`. Ainda não existe tela de distribuição; a futura deve passar por esse método.
  - **Regra A (histórico da Coexistência, confirmada pela usuária em 08/12/2026):** só importa threads de números que já são contatos do CRM; os outros são ignorados, contados em `configuracoes.whatsapp_historico_ignoradas` e no log. Para importar todos: gravar `0` em `configuracoes.whatsapp_historico_so_contatos` (sem mudar código).
  - **Regra B (eco e "Não é lead", confirmada em 08/12/2026; o número é só do comercial, então "Não é lead" é para exceções):** mensagem da loja pelo celular para número novo cria só contato e conversa, marcada `iniciada_pela_loja` (selo "Iniciada pela loja"), sem oportunidade. A 1ª mensagem do cliente nessa conversa cria oportunidade normalmente, a não ser que a conversa esteja marcada "Não é lead" (`nao_lead_em`/`nao_lead_por`). O botão "Não é lead" fica no menu da conversa (gestor e dono da conversa, que são os únicos que a enxergam), com confirmação, "Desfazer" e auditoria (`conversa_nao_lead`, `conversa_nao_lead_desfeito`); a oportunidade que já existir não muda. Para mudar a regra: `WhatsappProcessador::localizar`.
  - **Regra G:** ficha de oportunidade antiga com conversa do contato ligada a outra oportunidade mostra "Ver conversa do contato".

## Rotas
- **Públicas:** GET/POST `/login`, GET/POST `/esqueci-senha`, GET/POST `/redefinir-senha?token=`.
- **Com login:**
  - POST `/sair`
  - GET `/`: Início, com cartões zerados
  - GET/POST `/conta/senha`
  - **"Em breve":** `/painel/trafego`, `/painel/atendimento`
  - **Etapa 2:**
    - GET `/contatos`, `/contatos/novo`, `/contatos/{id}`, `/contatos/buscar?q=` (JSON); POST `/contatos/salvar`
    - POST `/contatos/mesclar` e `/contatos/{id}/excluir-lgpd` (só gestor; LGPD exige digitar EXCLUIR)
    - POST `/oportunidades/criar` (modal; 409 com `oportunidade_id` quando o WhatsApp já tem oportunidade aberta)
    - GET `/oportunidades/{id}` (página) ou `?parcial=1` (HTML do painel lateral)
    - POST `/oportunidades/{id}/dados`, `/ambientes/salvar`, `/ambientes/apagar`, `/propostas/salvar` (multipart), `/anotacoes`
    - POST JSON `/oportunidades/{id}/mover` `{etapa_id, extras}` → `{ok, cartao}` ou 422 `{erro, exige}`
    - GET `/oportunidades/{id}/propostas/{id}/arquivo` (PDF com `Content-Security-Policy: sandbox`)
    - GET `/kanban?funil=&linha=&origem=&campanha=&vendedor=&de=&ate=&so_testes=&q=`, GET JSON `/kanban/atualizacoes?desde=` (polling de 20 s, só com a aba visível)
    - GET `/leads` (filtros + paginação de 50), `/leads/exportar` (CSV `;` UTF-8 com BOM, proteção contra fórmula, em lotes de 1000), `/leads/finalizados?mes=AAAA-MM` (leads de teste aparecem com selo e ficam fora da soma)
  - **Etapa 3:**
    - GET `/tarefas?aba=atrasadas|hoje|semana|concluidas&tipo=&p=`; POST `/tarefas/salvar`, `/tarefas/{id}/concluir`, `/tarefas/{id}/reabrir`
    - GET JSON `/alertas` (contadores, `ultimo_alerta_em`, últimas 10 notificações); POST JSON `/notificacoes/lidas` `{ids: [...]}`
    - GET JSON `/oportunidades/buscar?q=` (ligar tarefa a uma oportunidade)
    - Polling envia o cabeçalho `X-Polling: 1`, que não renova a sessão (a aba esquecida expira nas 8 h)
  - **Etapa 4:**
    - GET `/conversas?c=ID` (caixa de entrada), GET JSON `/conversas/lista?filtro=&q=&offset=`, `/conversas/{id}` (cabeçalho, painel e mensagens), `/conversas/{id}/mensagens?antes=` (mais antigas), `/conversas/templates`
    - GET `/conversas/midia/{id}` (`?baixar=1` para download)
    - POST `/conversas/{id}/enviar` (multipart: texto, arquivo, `confirmar`), POST JSON `/conversas/{id}/template` `{nome, idioma, valores, confirmar}`, POST `/conversas/{id}/encerrar` e `/reabrir`, POST `/conversas/{id}/nao-lead` e `/e-lead` (desfazer)
    - GET JSON `/api/novidades?desde=&conversa=&alertas=1` (polling único da aba: 5 s com conversa aberta, 15 s sem, só com a aba visível; 204 quando não há nada; traz os alertas do cabeçalho a cada 30 s e desliga o polling de 30 s do layout nessa página)
    - POST `/oportunidades/{id}/atribuicao` (só gestor)
    - **Webhook (fora do Roteador, sem login e sem CSRF; protegido pela assinatura):** GET/POST `/webhooks/whatsapp.php`. URL a cadastrar no app da Meta: `https://crm.mobihauss.com.br/webhooks/whatsapp.php`. Sem assinatura válida: 403; corpo acima de 3 MB: 413.
- **Só gestor:**
  - GET `/configuracoes?aba=funis|listas|horario|empresa|automacoes|whatsapp`
  - POST `/configuracoes/whatsapp/salvar`, `/verify-token`, `/status`, `/testar-envio`, `/reprocessar` (Reprocessar erros), `/respostas/salvar`, `/respostas/{id}/apagar`
  - POST `/configuracoes/automacoes/salvar`
  - POST `/configuracoes/funis/salvar` e `/configuracoes/etapas/salvar`
  - POST JSON `/configuracoes/etapas/ordenar` e `/configuracoes/listas/ordenar`
  - POST `/configuracoes/listas/salvar`, `/configuracoes/horario/salvar` e `/configuracoes/empresa/salvar`
  - GET `/usuarios`, `/usuarios/novo`, `/usuarios/{id}/editar`; POST `/usuarios/salvar`. Essas páginas estão prontas, mas ocultas no menu na v1.
- Todo POST exige CSRF; o próprio Roteador confere. Rotas JSON devolvem 401 ou 403 em JSON.

## Banco (migration 001_estrutura_inicial.sql)
Todas as tabelas de negócio têm `criado_em` e `atualizado_em`. A exclusão de leads é lógica (`excluido_em`).

**Acesso**
- `usuarios`: id, nome, email (único), senha_hash, perfil ENUM(gestor, vendedor), ativo, ultimo_login_em, tentativas_login, bloqueado_ate.
- Tabelas auxiliares criadas a mais nesta etapa:
  - `senha_tokens`: hash do token, expira_em, usado_em.
  - `lembrar_tokens`: seletor e validador_hash.
  - `tentativas_acesso`: acao, ip_hash e data.
  - `migrations`: controle do Migrador.

**Configuração e listas**
- `configuracoes`: chave, valor. Seeds:
  - `alerta_sem_atendimento_min` = 10
  - `fuso_horario` = America/Sao_Paulo
  - `horario_comercial` em JSON, `{"seg":["08:00","18:00"],...,"sab":null,"dom":null}`. Valor provisório: o gestor precisa confirmar.
  - `empresa_nome`, `empresa_cnpj`, `empresa_whatsapp`, `empresa_email`, `empresa_endereco`, `empresa_cidade`, `empresa_uf`
- `listas`: id, tipo, valor, ordem, ativo, margem_percentual (só no tipo linha).
  - Tipos com seed (56 itens): linha, tipo_produto, situacao_imovel, faixa_orcamento, motivo_perda, motivo_nao_qualificado, origem, tipo_anotacao, motivo_cancelamento.

**Funis e etapas**
- `funis`: id, nome, tipo_produto_id (FK listas), ordem, ativo. Seeds: Planejados e Série.
- `etapas`: id, funil_id, nome, ordem, tipo ENUM(aberta, ganho, perdido, nao_qualificado, cancelado), cor, probabilidade, exige_valor_orcamento, exige_motivo, marca_qualificado, ativa.
  - Seeds: 11 etapas em Planejados e 9 em Série, com os marcadores do documento.
  - A probabilidade vem 0, exceto na etapa ganho (100); o gestor preenche.
  - **Regra:** nada usa o nome da etapa, só o tipo e os marcadores.

**Contatos e oportunidades**
- `contatos`: whatsapp E.164 único, whatsapp_variante (indexada), contato_mesclado_em_id, email, cidade, uf, bairro, cep, endereco, aniversario, cliente_recorrente, consentimento_origem, observacoes, excluido_em.
- `oportunidades`: todos os campos do documento.
  - Inclui qualificado (null, 0 ou 1), valor_orcamento, valor_venda e data_venda.
  - Atribuição: campanha_id, conjunto_id, anuncio_id e ctwa_clid em VARCHAR, e atribuicao_tipo ENUM(ctwa, frase, manual, nenhuma).
  - Também venda_presencial, fechado_em, cancelado_em, motivo_cancelamento_id e excluido_em.
  - Índices em etapa, vendedor, criado_em, anuncio_id, data_venda e atualizado_em.
- `oportunidade_ambientes`
- `propostas`: versão única por oportunidade; status rascunho, enviada, aceita, recusada ou substituida.
- `toques_anuncio`

**Agenda e pós-venda**
- `compromissos`: tipo, inicio, fim, responsavel (FK usuarios), status ENUM(agendado, realizado, nao_compareceu, cancelado).
- `pedidos`: numero único, status contrato, em_producao, pronto, entregue, montado ou concluido; nps.
- `assistencias`

**Histórico, tarefas e metas**
- `historico_etapas`, `anotacoes` (tipo_id → listas), `tarefas` (origem manual ou automatica).
- `metas`: mes 'YYYY-MM', usuario_id (null = meta da loja). A coluna gerada `usuario_chave` garante uma meta por mês e usuário.

**WhatsApp**
- `conversas`
- `mensagens`: wamid único.
- `referrals`

**Migration 002_followup_anotacoes.sql (Etapa 2)**
- `anotacoes.proximo_followup_em` DATETIME NULL (UTC) com índice. A Etapa 3 transforma em tarefa.

**Meta Marketing API**
- `meta_campanhas`, `meta_conjuntos`, `meta_anuncios`: id da Meta em VARCHAR(32), com linha_id e frase_inicial.
- `meta_insights_diarios`: PK (data, nivel, objeto_id); a data é a data local da conta de anúncios.

**Conversões, webhook e auditoria**
- `eventos_conversao`: event_id único.
- `webhook_log`
- `auditoria`

**Chaves estrangeiras (ON DELETE)**
- CASCADE: filhos de contato e de oportunidade. Isso permite o apagamento LGPD da Etapa 2.
- SET NULL: listas e usuários.
- RESTRICT: funis e etapas.

## Migrations depois da 001
- `002_followup_anotacoes.sql`: `anotacoes.proximo_followup_em`.
- `003_tarefas_notificacoes.sql`: `tarefas` ganhou descricao, cancelada_em, automacao, chave_automacao (única), anotacao_id, criado_por; `etapas.dias_parada`; tabela `notificacoes`; configuração `automacoes` (JSON).
- `004_primeira_resposta_existentes.sql`: preenche `primeira_resposta_em` das oportunidades que já existiam (primeira anotação depois da criação, primeira mudança de etapa ou estar além da 1ª etapa). Sem isso, ligar a Etapa 3 mostraria todos os leads antigos como sem atendimento.
- `005_whatsapp.sql` (Etapa 4):
  - `contatos.wa_user_id` (BSUID).
  - `conversas`: `wa_id` pode ser nulo; novos `wa_user_id`, `aguardando_desde`, `referral_em`, `janela_entrada_expira_em`, `ultima_saida_em`, `followups_sem_resposta`, `previa`.
  - `mensagens`: origem `cliente`; status `enviando` e `reproduzida`; `contexto_wamid`, `erro_codigo`, `pricing_tipo`, `midia_status` (pendente/baixada/falhou/expirada/apagada), `midia_tamanho`, `midia_nome`, `midia_sha256`, `midia_tentativas`, `historico`, `editada_em`, `apagada_em`.
  - Tabela `mensagem_status` (único wamid + status; limpeza após 90 dias). Tabela `respostas_rapidas` (atalho único).
  - `referrals`: `image_url`, `video_url`, `thumbnail_url`, `welcome_message`.
  - `webhook_log`: `tentativas`, `processando_desde`, `processado_em`.
  - `oportunidades`: `primeira_resposta_origem`, `primeira_resposta_usuario_id`, `primeira_resposta_min`, `msgs_fora_horario`, `followups_sem_resposta`.
  - Configurações: `whatsapp_phone_number_id`, `whatsapp_waba_id`, `whatsapp_app_id`, `whatsapp_graph_versao` (v27.0), `whatsapp_verify_token`, `whatsapp_templates_ativos` (0), `whatsapp_cota_servico_mensal` (1000), `whatsapp_retencao_midia_dias` (180), `whatsapp_alerta_espaco_mb` (2048).
- `006_whatsapp_ajustes.sql` (correções da Etapa 4, 08/12/2026):
  - `conversas.iniciada_pela_loja` (0/1), `conversas.nao_lead_em` e `conversas.nao_lead_por` (FK usuários, SET NULL).
  - Índice `mensagens.idx_msg_status_criado` (status, criado_em) para o cron de "enviando".
  - Configurações `whatsapp_historico_so_contatos` (1) e `whatsapp_historico_ignoradas` (0).

## Crons
- `app/cron/migrate.php`: aplica migrations pendentes. Uso pela linha de comando: `php .../app/cron/migrate.php`. Não precisa ficar agendado.
- `app/cron/run.php` (Etapa 3): **agendar no hPanel a cada 5 minutos**: `*/5 * * * * /usr/bin/php /home/USUARIO/domains/DOMINIO/app/cron/run.php` (conferir o caminho do PHP 8.3 no hPanel). Só roda pela linha de comando (403 pela web), tem trava contra duas execuções ao mesmo tempo e grava `cron_ultima_execucao`, mostrada em Configurações > Automações.
- Na Etapa 4 o mesmo `run.php` também processa o `webhook_log` pendente (quando o servidor não tem `litespeed_finish_request`/`fastcgi_finish_request`, ou quando o processamento falhou), baixa mídias pendentes, expira e aplica a retenção de mídia, avisa o espaço usado e limpa `webhook_log` (processados > 30 dias) e `mensagem_status` (> 90 dias). Cada parte tem try/catch próprio. Desde 08/12/2026 também marca como "falhou" as mensagens presas em "enviando" há mais de 10 min; e é o cron que baixa as mídias além da primeira de cada aviso.

## Configurações necessárias (`app/config.php`)
- `app.url`, `app.chave` (gerada), `app.cdn`, `app.debug` (false em produção).
- `db.*`: host, porta, nome, usuario, senha.
- `whatsapp.*` (Etapa 4): `token` (token de sistema permanente), `app_secret` (assina o webhook), `graph_base` (`https://graph.facebook.com`). Vêm vazios no exemplo e no instalador; a usuária digita no `app/config.php` pelo Gerenciador de arquivos. Os IDs (phone number, WABA, app) e o verify token ficam em Configurações > WhatsApp.
- `email.*`: modo smtp, smtp.hostinger.com, porta 465. Conta definida pela usuária: **financeiro@mobihauss.com.br** (smtp_usuario e remetente). A senha (smtp_senha) a usuária digita direto no `app/config.php` pelo Gerenciador de arquivos do hPanel; sem ela a recuperação de senha não envia e-mail.

## Instalação
1. Subir `app/` ao lado de `public_html/`, fora da pasta pública. Se a pasta do subdomínio for outra, ajustar `public_html/caminho_app.php`.
2. Criar um banco MySQL vazio no hPanel.
3. Abrir `/install.php`. Ele testa o PHP e as extensões e pede a chave de instalação, que está em `app/storage/instalacao.chave` e se lê pelo Gerenciador de arquivos. Depois pede o banco, a URL e o gestor.
4. O instalador grava `config.php`, roda as migrations, cria o gestor e se bloqueia com `instalado.lock`.
5. Apagar `install.php` em seguida.

## Testes da etapa (cópia local: Apache + MariaDB 10.11 + HTTPS)
Todos os testes mínimos passaram:
- instalação do zero
- login certo e errado
- bloqueio após 5 erros, inclusive com requisições em paralelo
- recuperação de senha com link de uso único e validade de 1 h
- CSRF recusando POST sem token
- edição de etapas e listas, arrastando e com as setas
- `/app/config.php`, `/caminho_app.php` e `/.htaccess` respondendo 403

A interface foi conferida em 390x844, 1366x768 e 1366x625: sem rolagem lateral, alvos de 44px, campos com fonte de 16px, axe sem violações de contraste no layout e console sem erros. Os prints estão em `crm-etapa1/testes/` (pasta do projeto).

## Testes da Etapa 2 (cópia local)
- Testes mínimos do documento, todos passaram: duplicidade por WhatsApp (com e sem o 9º dígito, pelo modal e pelo cadastro, inclusive dois cadastros ao mesmo tempo); mover cartões em todas as regras (orçamento, ganho, perdido, não qualificado, cancelado, cancelar o modal desfaz); recusa de venda sem valor, com valor 0 e com data futura; histórico gravado; CSV (BOM, `;`, acentos, fórmula neutralizada, WhatsApp como texto); Kanban atualizando em outra aba; exclusão LGPD.
- Revisão de código e segurança (skill 02): SQL, XSS, CSRF, escopo/IDOR, upload e CSV sem falhas. As corridas apontadas (dois usuários movendo o mesmo cartão; contato duplicado pelas duas variantes; versão de proposta repetida) foram corrigidas e repetidas: 0 inconsistências, 0 duplicados, 0 erros 500.
- Navegador (skill 08) em 390x844, 1366x768 e 1366x625: sem erros de JS, sem 5xx, inputs com 16px, foco visível, modais com foco preso; corrigidos a rolagem lateral do Kanban, o "Mover para…" que movia com a seta do teclado (agora tem botão Mover) e o foco que se perdia ao fechar painel e modais. Prints em `crm-etapa2/testes/` (pasta do projeto).
- Não testado aqui: ViaCEP com sucesso (a rede deste ambiente bloqueia; a falha é silenciosa), Excel real, Safari e permissão de vendedor pela tela (testada por requisição).

## Testes da Etapa 3 (cópia local)
- Testes mínimos do documento, todos passaram: orçamento cria 4 follow-ups; perdido cancela; venda fechada cancela e cria a recompra de +180 dias; cron duas vezes seguidas (e duas ao mesmo tempo) não duplica; alerta de 10 min respeitando o horário comercial (lead de domingo 22h alerta segunda 8h10; 17h55 alerta 8h05 do dia seguinte).
- Revisão de código e segurança (skill 02): CSRF, escopo do vendedor (tarefas, notificações, alertas, busca), SQL, XSS e cron pela web sem falhas. Corrigidos: observação na criação marcava o lead como respondido (crítico); leads antigos e enxurrada de e-mails no primeiro cron (migration 004 + e-mail agrupado); ganho/perdido não cancelava follow-up da anotação; sino marcava como lidas notificações não exibidas; erro 500 com página enorme; follow-ups fora do expediente; resumo diário sem nova tentativa; horário sem nenhum dia aberto; `INSERT IGNORE` trocado por `ON DUPLICATE KEY UPDATE`; polling renovando a sessão.
- Navegador (skill 08) em 390x844, 1366x768 e 1366x625: abas, filtros, criar/editar/concluir/reabrir, atalho pós follow-up, sino, Início, Automações, permissões do vendedor, axe sem violações. Corrigidos: "Alerta de parada (dias)" sumia ao reeditar a etapa; som não tocava para lead novo com mais de 20 na lista (e agora só toca depois de um clique na página, regra do navegador); erro em Automações apagava o digitado; hora padrão no fuso da loja; foco depois do atalho; link do cliente com 44 px.
- Regressão das correções: 24 de 24 verificações passaram, mais a limpeza do lembrete de proposta substituída e a janela do resumo diário (script e prints em `crm-etapa3/testes/regressao/`).
- Não testado aqui: som ouvido de verdade (conferido contando chamadas ao áudio), SMTP real, Safari, cron do hPanel.

## Testes da Etapa 4 (cópia local, Graph API simulada em 127.0.0.1:8099)
- Webhook (47 verificações): GET de verificação certo e errado; assinatura ausente/errada → 403; corpo > 3 MB → 413; payload repetido não duplica; número novo cria contato + oportunidade; variante sem o 9º dígito acha o mesmo contato; referral grava anúncio e `ctwa_clid` e vira toque em oportunidade existente; plano B pela frase inicial; eco do celular aparece e zera o "sem resposta" sem abrir janela; status entregue/lida sem regredir e com pricing; mídia de entrada (imagem, áudio, documento) baixada e mime falso recusado; todos os tipos de mensagem; edição e revogação; histórico fora de ordem; state sync; corrida de duas mensagens ao mesmo tempo (um contato, uma oportunidade); linha inválida vai a processado=2 depois de 5 tentativas sem travar a fila.
- Caixa de entrada (44 verificações): envio de texto e de imagem com legenda (upload para /media), mídia servida com sandbox, aviso de custo (cancelar não envia e preserva o texto; confirmar envia), janela fechada bloqueando na tela e no servidor, templates ocultos quando desligados e enviados quando ligados, polling trazendo mensagem nova e 204 sem novidade, ficha com aba Conversa, escopo do vendedor (404 em conversa, mensagens, envio e encerrar de outro; lista sem conversas de outro; 403 na aba WhatsApp).
- Ficha (13 verificações): correção de atribuição (anúncio → conjunto e campanha, auditoria, ID inválido 422, sem CSRF recusado, vendedor 403 e sem formulário), "Abrir conversa" na ficha, no contato e na tarefa.
- Layout em 390x844 e 1366x768: sem rolagem lateral, alvos de 44 px, campos de 16 px, console sem erros e sem bloqueio de CSP. Prints em `crm-etapa4/testes/`.
- Não testado aqui: Meta real (ver "Depende de teste com a Meta" nas pendências), LiteSpeed (`litespeed_finish_request`), Safari.

## Correções da revisão (02) e dos testes (08) da Etapa 4 (08/12/2026, cópia local)
- Provas originais repetidas e passando: ex-vendedor sem leitura e sem envio depois da troca de vendedor (`/tmp/rev4/t19.js`: 404 na conversa, no envio e na ficha); payload com mensagem inválida não trava a boa (`t15.js`); encerrar não tira o lead do alerta (`t10.js`/`t9.js`); corrida com BSUID com 1 contato, 1 conversa e 1 oportunidade em 3 rodadas (`t5.js`); "fatura.exe" que é texto vira "fatura.txt" (`t14.js`).
- Provas novas em `/tmp/pw/e4f/`: `f2_isolamento.js` (14/14: item com erro forçado no banco, itens bons gravados na 1ª tentativa, processado=2 depois de 5, Reprocessar erros com CSRF, 403 para vendedor, sem duplicar), `f5_hosts_midia.php` (21/21: hosts da Meta, IP privado e loopback, sufixo falso, porta, graph_base local, extensão real), `f7_f8_webhook.js` (9/9: profundidade 64 → 400, 50 recusas = 1 linha + resumo), `f_regras.js` (43/43: troca de vendedor, regras A, B e G, referral vazio, custo do lead de anúncio, cota com índice e cache, "enviando" de 10 min, cursor de 5 s, 1 download por processamento), `f_ui.js` (47/47 em 390x844, 1366x768 e 1366x625: lista dentro da largura, hora e não lidas visíveis, axe sem violações, placeholder cabendo, faixa vermelha, ícone de pessoa, "Não é lead", confirmação ao encerrar).
- Regressão: `b_webhook.js` 43/47 com a regra A ligada (as 4 diferenças são o histórico de número que não é contato, agora ignorado de propósito) e 47/47 com `whatsapp_historico_so_contatos = 0`; `c_caixa.js` 44/44; `d_ficha.js` 13/13; `smoke.js` sem erros de console (só os interruptores de 20 px já aceitos); `u6_layout_a11y.js` (axe) sem violações nas três larguras.

## Pendências
- **Etapa 4: depende de teste com a Meta real (número de teste ou o número da loja em Coexistência):**
  - Assinatura com o app secret real e o GET de verificação pelo painel da Meta.
  - Formato real de `smb_message_echoes`, `history`, `smb_app_state_sync` e da edição/revogação de mensagem (tratados de forma defensiva; o formato da edição e o `sha256` da mídia estão marcados como não confirmados no código).
  - BSUID (`user_id`) sem número: contato criado só com BSUID usa uma trava própria, separada da trava por número.
  - `pricing` e `conversation.expiration_timestamp` nos status (alimentam o custo e a entrada gratuita).
  - Envio de mídia e de template com o token real; lista de templates aprovados da WABA.
  - Mídia de 100 MB e tempo de download no LiteSpeed da Hostinger.
- **Etapa 4: decisões tomadas que a usuária pode querer mudar:**
  - **Quem distribui os leads novos do WhatsApp (v1: só o gestor, fica assim por enquanto; decidir quando houver vendedores).** Hoje a oportunidade criada pelo WhatsApp entra sem vendedor (só o gestor vê a conversa até atribuir). Opções: o gestor distribui à mão (atual), rodízio automático entre vendedores ativos, ou fila "pega quem responder primeiro". A atribuição deve passar por `OportunidadeRepository::atualizar` (mantém a conversa coerente e auditada).
  - Regras A e B (histórico só de contatos; eco não cria oportunidade e botão "Não é lead"): aplicadas pela recomendação, aguardando a confirmação da usuária (ver Regras implementadas).
  - Regra F (encerrar não apaga o alerta) e G (link "Ver conversa do contato"): aplicadas.
  - Contato que só aparece por eco do celular ou por histórico não ganha oportunidade (a 1ª mensagem do cliente cria, salvo "Não é lead").
  - Cliente que volta depois de uma venda ganha (`ganho`) recebe oportunidade nova.
  - A entrada gratuita só é aberta por resposta pelo CRM (a resposta pelo celular não é conhecida a tempo).
  - Reação do cliente não abre a janela de 24 h (escolha conservadora).
  - A cota mensal grátis usa o mês do calendário no fuso da loja.
  - O webhook não usa `OportunidadeService::criar` (que pede dados do formulário): o processador cria a oportunidade direto, dentro da mesma trava por número.
- **Etapa 4: para a publicação (skill 11):**
  - Preencher `whatsapp.token` e `whatsapp.app_secret` no `app/config.php` do servidor (a usuária digita) e os IDs em Configurações > WhatsApp; cadastrar a URL do webhook e o verify token no app da Meta e assinar os campos `messages`, `smb_message_echoes`, `history`, `smb_app_state_sync` e `account_update`.
  - Rodar as migrations 005 e 006 (`app/cron/migrate.php`).
  - Conferir que `app/storage/cache/` existe e é gravável (contador de recusas do webhook e cache da cota).
  - `upload_max_filesize` e `post_max_size` de pelo menos 100M se quiser enviar documentos grandes pelo CRM (a tela mostra o limite real).
  - Confirmar que `app/storage/midia/` fica fora da pasta pública e tem espaço; acompanhar o aviso de espaço.
- **Usuária:**
  - Digitar a senha do e-mail financeiro@mobihauss.com.br em `app/config.php` (campo smtp_senha) e conferir smtp_usuario e remetente com esse e-mail.
  - Confirmar o horário comercial e as probabilidades das etapas em Configurações.
  - Informar a cidade e a área atendida e o e-mail do gestor (ficha do projeto).
- **Publicação (Etapa 8, ou quando for pedida), skill 11:**
  - Conferir o `.htaccess` no LiteSpeed da Hostinger, porque o teste foi feito no Apache.
  - Confirmar que a pasta do subdomínio deixa `app/` fora de qualquer `public_html`.
  - Conferir os hashes SRI contra o jsDelivr real.
  - Testar o SMTP real.
- **Melhorias aceitas, de baixo impacto:**
  - Interruptores com 20 px de altura; o rótulo clicável e a linha têm 44 px.
  - O foco do X do menu do celular aparece cinza, não laranja.
  - Tab "morto" no modal, que é o comportamento padrão do Bootstrap.
  - `ConfiguracoesController` com cerca de 350 linhas: separar quando crescer.
- **Para as próximas etapas (vindo da Etapa 3):**
  - (Feito na Etapa 4) Critério de "sem atendimento" pela última mensagem do cliente sem resposta (`conversas.aguardando_desde`) e primeira resposta pelo WhatsApp.
  - Oportunidade reaberta depois de perdida não recria os follow-ups do orçamento já cancelados (a atendente cria à mão).
  - Religar a regra de orçamento cria as tarefas dos orçamentos enviados nos 2 dias anteriores.
  - O indicador de tarefas do cartão do Kanban se atualiza ao recarregar ou quando a oportunidade muda (não a cada tarefa concluída em outra aba).
  - O e-mail diário conta como atrasadas as tarefas de antes de hoje; a tela conta até agora.
- **Para as próximas etapas (vindo da Etapa 2):**
  - (Feito na Etapa 4) Webhook cria contato e oportunidade sob a trava por número; preenche `primeira_mensagem_em`/`primeira_resposta_em`; a exclusão LGPD apaga mídia e `webhook_log` do número.
  - Etapa 6: usar `Eventos::aoMudarEtapa` (chamado fora da transação); prever evento quando o valor da venda muda por ambientes (`recalcularVenda`); a LGPD deve tratar `eventos_conversao.payload_json`.
  - O polling não percebe troca de nome do contato nem exclusão LGPD até recarregar a página.
  - "Outro" nos motivos e a sugestão de funil (Cama → Série) dependem do texto da lista; se o gestor renomear, a regra muda. Avaliar um marcador na tabela `listas` numa migration futura.
  - Mesclar mantém cada oportunidade com a própria origem de anúncio (não existe origem no contato) e pode deixar o contato com duas oportunidades abertas.
  - Busca por nome/telefone vai na URL e aparece no log de acesso do servidor (padrão de busca por GET).
- **Publicação (skill 11):** conferir no hPanel `upload_max_filesize` e `post_max_size` de pelo menos 12M (PDF das propostas até 10 MB); hoje a mensagem mostra o limite real.

### Regressão final da Etapa 4 (08/12/2026, cópia local)
- Regressão independente (skill 08): 10 de 10 itens aprovados (ex-vendedor sem acesso, lote com item ruim, encerrar mantém alerta, BSUID simultâneo, mídia, custo, regras A/B/G, testes mínimos, telas em 390x844/1366x768/1366x625 com axe sem violações, smoke das etapas 1 a 3). Prints `crm-etapa4/testes/r_*.png`.
- Ajustes depois da regressão: mídia com endereço fora da Meta vira falha definitiva na 1ª tentativa; conversa que deixou de ser da pessoa sai da lista ao ser clicada ou quando o polling avisa.
- Melhoria aceita: em 390 px o título da página no topo fica cortado (o menu mostra a página ativa).

# ESTADO DO PROJETO — CRM Mobi Hauss

Atualizado ao fim da **Etapa 9 (pós-venda e agenda, SRI dos arquivos de CDN e troca de vendedor)**, com os ajustes pedidos pela usuária depois do portão (troca de vendedor e venda desfeita), em 08/12/2026 (branch `etapa9-posvenda-agenda`, feita a partir da `main` 548583f com as Etapas 1 a 8). **Nada foi publicado na Hostinger.** A release v1.0.0 é criada pela usuária depois do merge; a migração ("Migração do GitHub para a Hostinger", com o item 4 da Etapa 8) começa só depois disso. Este arquivo é o único contexto que a próxima etapa recebe.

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
  - `assets/css/app.css`, `assets/js/app.js` (geral), `assets/js/campanhas.js` (Etapa 5: Campanhas e carga inicial), `assets/js/painel.js` (Etapa 7: gráficos, filtros, ordenar/expandir e barras de meta; só nas páginas com `usaChart` e no Início) e `assets/js/oportunidades.js` (máscara de WhatsApp, ViaCEP, modal Nova oportunidade, Kanban, ficha, formulários por fetch; carregado só na área logada)
- `app/`: fora da pasta pública
  - `bootstrap.php`
  - `config.php`: gerado pelo instalador
  - `config.exemplo.php`
  - `src/Core`, `src/Repository`, `src/Service`, `src/Controller`
  - `views/`
  - `cron/`
  - `migrations/`
  - `storage/`: logs, sessões, cache, `instalado.lock`
- `ferramentas/` (Etapa 7): `seed_paineis.php`, só para a cópia local. **Nunca publicar na Hostinger.**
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

### Criado na Etapa 5 (Meta Marketing API, só leitura)
- Pesquisa com fontes oficiais abertas em 08/12/2026: `crm-etapa5/pesquisa_meta_marketing.md` (pasta do projeto). Versão v27.0 (lançada em 04/11/2026); endpoints `/act_{id}/campaigns|adsets|ads|insights` e `GET /{id}`; paginação por `paging.next`; erros 190/102 (token), 10/200–299 (permissão), 4, 17, 32, 341, 613 e 80000–80014 (limite); cabeçalhos `X-Business-Use-Case-Usage`, `X-FB-Ads-Insights-Throttle` e `X-Ad-Account-Usage`; action_type `onsite_conversion.messaging_conversation_started_7d` ("Messaging Conversations Started", vigente em `actions`; saiu só de `unique_actions` em 30/10/2024); assíncrono não usado (cota de `min(10, anúncios)` jobs por 24 h desde 2026).
- **Service:**
  - MetaAdsConfig: conta (`meta_ads_conta_id`, padrão act_3131376827060493), versão (`meta_ads_graph_versao`, padrão v27.0, separada da do WhatsApp), action_type (`meta_ads_action_conversa`), token e `graph_base` só no `app/config.php` (chave `meta_ads`), aviso de token (`meta_ads_alerta`), pausa por limite (`meta_ads_pausado_ate`), link do Gerenciador de Anúncios.
  - MetaGraph (+ MetaGraphErro): só GET; `get()` e `todos()` com opções `timeout` e `tentativas`. Paginação: segue `paging.next` só na mesma origem configurada (esquema, host e porta, sem usuário/senha) **e com caminho começando por `/vNN.N/`**; tira o `access_token` que a Meta põe na URL; o token vai sempre em `Authorization: Bearer`. **Prazo total por execução** (`definirPrazo`): conferido antes de cada chamada e de cada página; o timeout de cada chamada nunca passa do que sobra (com menos de 5 s, nem começa: erro `prazo`). Timeouts: 60 s (insights), 30 s (estrutura), 10 s (`GET /{id}`), 20 s (Testar token). **Nova tentativa só em falha de conexão rápida (não conectou, < 5 s) e em 5xx/código 1 ou 2** (até 2, esperas de 2 s e 4 s, se couber no prazo); chamada que esgotou o tempo nunca é repetida. **Limite de uso não repete:** devolve o erro com o tempo de espera = maior entre `estimated_time_to_regain_access` (X-Business-Use-Case-Usage, minutos) e `reset_time_duration` (X-Ad-Account-Usage, segundos), e o MetaSync pausa (mínimo 15 min). Erros classificados em token, permissão, limite, temporário, conexão, prazo, dados_demais (100/1487534), parâmetro, config; mensagens em português; token e `access_token=` apagados de qualquer texto.
  - MetaAdsConfig: `erroGraphBase()` recusa `meta_ads.graph_base` com http quando o host não é 127.0.0.1/localhost (e qualquer caminho, consulta, usuário/senha); a recusa vira erro `config` sem nenhuma chamada e aparece em Configurações > Anúncios Meta.
  - MetaSync: tudo sob a trava própria `GET_LOCK('crm_meta_sync')` (cron, botão e carga nunca juntos), **fora da trava `crm_cron_run`/flock do WhatsApp**, e registrado em `meta_sync_execucoes`. Prazos: cron 120 s, botão 240 s, lote da carga pela tela 150 s, Testar token 30 s, atribuição manual 15 s; uma parte (estrutura, lote) só começa com 30 s ou mais de prazo.
    - `estrutura()`: campanhas, conjuntos e anúncios (vivos + `effective_status=["ARCHIVED"]`), upsert sem tocar em `linha_id`/`frase_inicial`; pai que não veio é lido pelo ID; marca `visto_em`; grava `meta_ads_estrutura_ok_em`; depois resolve atribuições.
    - `insights($de, $ate)`: `level=ad`, `time_increment=1`, `time_range`, campos date_start, campaign_id, adset_id, ad_id, spend, impressions, reach, inline_link_clicks, actions, filtro `ad.effective_status` com todos os status do anúncio (inclui pausado, arquivado e excluído), `limit=500`. Upsert por (data, nível, objeto) no nível anúncio; conjunto e campanha somados em SQL (DECIMAL) e gravados com upsert; linhas que a Meta deixou de devolver no período são apagadas (reprocessar não deixa sobra). **Toda gravação de insights confere a trava** (`insights()` pega a trava se quem chamou não a tem, ou recusa com erro `ocupado`; a gravação recusa sem a trava), então duas execuções nunca apagam nem sobrescrevem o período uma da outra. Cada dia lido com sucesso entra em `meta_insights_dias` (cobertura, mesmo sem gasto). Período grande demais é dividido ao meio. Objetos citados e ausentes no cadastro: `GET /{id}` (até 20) ou registro mínimo. Conferência: total diário da conta (`level=account`) comparado com a soma dos anúncios (`meta_ads_conferencia`).
    - `resolverAtribuicoes($limite)`: oportunidades com `anuncio_id` e sem campanha ou conjunto recebem `conjunto_id` e `campanha_id` **do anúncio**, só quando a campanha está vazia ou é a mesma do anúncio (nunca campanha de um anúncio com conjunto de outro) e **nunca em `atribuicao_tipo = 'manual'`**; `linha_principal_id` se vazia; anúncio fora do banco → `GET /{ad_id}` na hora (timeout 10 s, sem nova tentativa, até N por execução; "não existe" espera 24 h em `meta_ads_nao_encontrados`; limite ou token registram pausa/aviso e param as buscas); auditoria `atribuicao_resolvida`.
    - `janelaRecuperacao()` (de min(último dia ok − 3, hoje − 3) até hoje, no máximo 30 dias; "último dia ok" = `meta_ads_insights_ok_ate`), `lotes()` (7 dias), `diasSemInsights()` (dias sem cobertura entre o início da carga, ou o 1º dia lido, e hoje; não avisa com carga em andamento), `slotReleitura()`.
    - `cron()`, `sincronizarAgora()` (estrutura + janela de recuperação em lotes), `testarToken()` (lê nome, status, moeda e `timezone_name` da conta), carga inicial (`iniciarCarga`, `loteCarga`, `cancelarCarga`; estado em `meta_ads_carga`).
    - Erro de token/permissão grava `meta_ads_alerta` (some na próxima chamada que funcionar); limite grava `meta_ads_pausado_ate` (mínimo 15 min).
- **Repository:** MetaRepository (`arvore($de, $ate, $filtro)`, `semOrigem()`, `campanhasParaSelecao()`, grupos e rótulos de status).
- **Controller:** CampanhasController (tela, salvar linha/frase, sincronizar, carga), MetaAdsConfigController (aba "Anúncios Meta"). `OportunidadesController::corrigirAtribuicao` aceita `voltar` (só `/campanhas` ou `/configuracoes`) e busca o anúncio na Meta quando ele não está no banco (timeout 10 s, sem nova tentativa, prazo 15 s; limite ou token registram pausa/aviso; sem token, com aviso ou pausado, segue como na Etapa 4). **Com anúncio conhecido, campanha e conjunto vêm sempre do anúncio; campanha enviada diferente → 422 "O anúncio pertence à campanha X".**
- **Telas:**
  - `/campanhas` (só gestor; item "Campanhas" no menu só para gestor): filtros de período (padrão últimos 30 dias, máximo 400) e status (todos, ativos, pausados, arquivados/excluídos, sem dados da Meta ou fora da sincronização — filtro e selo próprios —, com investimento); aviso "Faltam dados da Meta em N dia(s)" (também em Configurações); "Sincronizar agora"; cartões de investimento, conversas (Meta), leads no CRM e leads sem origem; árvore Campanha > Conjunto > Anúncio (`<details>`) com status, investimento, conversas, leads, selo "X% das conversas viraram lead" (conferência), link "Abrir no Gerenciador de Anúncios"; linha editável nos três níveis e frase inicial na campanha; soma das campanhas exibidas e total da conta quando há filtro; "Leads sem origem" (sem campanha, inclusive com ID de anúncio não reconhecido) com atribuição manual por campanha **ou** ID do anúncio (campos excludentes: preencher um limpa o outro; o mesmo na ficha), via a mesma ação da Etapa 4 (auditoria `atribuicao_corrigida`); a lista de campanhas vai uma vez só num `<template>` e o `campanhas.js` copia para cada seletor.
  - Configurações > Anúncios Meta: conta, versão, action_type; token preenchido ou não (nunca mostra o valor); Testar token (nome, status, moeda, fuso, aviso se o fuso da conta for diferente do da loja); aviso vermelho de token expirado/sem permissão; sincronização automática (horários, última estrutura, último dia de insights, último cron); últimas 10 sincronizações; último erro, uso informado pela Meta e conferência com o total da conta; carga inicial (1 a 365 dias, padrão 90) em lotes de 7 dias com barra de progresso, "Continuar agora" e "Cancelar carga".
- **Regras implementadas:**
  - **Datas:** a data dos insights é a `date_start` da Meta (fuso da conta), gravada como DATE, sem conversão. Os leads (`criado_em` em UTC) são contados pelo intervalo UTC do dia local (`Periodo::intervaloUtc`, fuso da loja = America/Sao_Paulo). Nunca se compara a DATE com UTC.
  - **Frase inicial:** vazia (remove) ou, no texto normalizado pelo mesmo normalizador da atribuição da Etapa 4 (`texto_normalizado`: minúsculas, sem acento, só letras e números), **pelo menos 3 palavras com 2 ou mais letras ou 15 letras/números** (`frase_inicial_suficiente()` em helpers.php; mesma regra em `campanhas.js`), e diferente (normalizada) da frase de outra campanha. "Olá!!!!!!!!!!!!" e "a b c" são recusadas. Dica na tela: "Use a mensagem pronta do anúncio, diferente por campanha; nunca uma saudação genérica". A atribuição da Etapa 4 (`WhatsappProcessador::atribuicao`) usa essa frase e ignora frase antiga que não cumpra a regra. Limite conhecido: uma saudação de 3 palavras ("Olá, bom dia") passa na regra; a dica orienta.
  - **Valores:** DECIMAL no banco; somas em SQL ou em centavos inteiros no PHP (sem float); a tela mostra a soma das campanhas exibidas.
  - **Alcance** não soma entre anúncios (pessoas únicas): fica gravado no nível conjunto/campanha como soma dos anúncios, mas a tela não mostra alcance.
  - **Objeto que sumiu da conta:** fica no banco; aparece como "Fora da última sincronização" (ou "Sem dados da Meta" se nunca veio da Meta, como as campanhas de teste da Etapa 4).

### Criado na Etapa 6 (API de Conversões para Business Messaging)
- Pesquisa com fontes oficiais abertas em 08/12/2026: `crm-etapa6/pesquisa_capi.md` (pasta do projeto). Confirmado: `POST /{versão}/{dataset_id}/events`; cada evento com `event_name`, `event_time` (Unix), `action_source: "business_messaging"`, `messaging_channel: "whatsapp"`, `user_data {whatsapp_business_account_id, ctwa_clid}` e `custom_data {currency, value}`; com `ctwa_clid` não precisa de telefone nem de outro dado pessoal; eventos aceitos: Purchase, LeadSubmitted, InitiateCheckout, AddToCart, ViewContent, OrderCreated, OrderShipped, OrderDelivered, OrderCanceled, OrderReturned, CartAbandoned, QualifiedLead, RatingProvided, ReviewProvided; `event_time` até 7 dias (um evento mais velho derruba o lote inteiro); até 1.000 eventos por chamada; um evento inválido recusa o lote; `test_event_code` no corpo principal; resposta `events_received`, `messages`, `fbtrace_id`; "Meta does not assist with deduplicating events for Conversions API for Business Messaging"; permissões `whatsapp_business_management` + `whatsapp_business_manage_events` e Marketing API Access Tier "Full Access". Não confirmado: janela de atribuição do `ctwa_clid`, ausência de `partner_agent` para anunciante direto, token por cabeçalho/corpo JSON.
- **Service:**
  - Conversoes: fila em `eventos_conversao`.
    - Mapa (editável): `lead` → LeadSubmitted (oportunidade criada; momento = `criado_em`), `qualificado` → QualifiedLead (qualificado = 1 pela etapa ou pela ficha; momento = 1ª vez que o CRM viu), `orcamento` → InitiateCheckout (`valor_orcamento` > 0; momento = `orcamento_enviado_em`; valor e BRL), `venda` → Purchase (etapa tipo ganho; valor = `valor_venda`, que já é a soma dos ambientes; momento = fim do dia da venda no fuso da loja, sem passar do registro), `cancelamento` → OrderCanceled (etapa tipo cancelado **e** Purchase já enviado; mesmo valor; a venda nunca é reenviada).
    - `aoAtualizar($id)`: gancho seguro (try/catch, nunca lança; dentro de outra transação não faz nada e a varredura do cron cobre). Chamado por `Eventos::aoMudarEtapa` (criação, inclusive pelo webhook, e mudança de etapa), `Eventos::aoSalvarProposta`, `Eventos::aoAtualizarOportunidade` (ficha: qualificado manual e lead de teste; `recalcularVenda` pelos ambientes). Só consultas locais: **nunca chama a Meta na requisição do usuário**.
    - `avaliar($id)`: transação com `SELECT ... FOR UPDATE` na oportunidade e nas linhas; cria a linha (event_id `crm-{oportunidade}-{chave}`, único) como `pendente`, `sem_ctwa_clid`, `teste` (lead de teste fora do modo teste) ou `expirado`; linha pendente acompanha valor e momento; linha pendente/teste/sem_ctwa_clid/desligado cuja condição deixou de valer vira `desfeito` (volta para pendente se a condição voltar); `enviando`, `enviado` e `falhou` nunca mudam aqui. Evento desligado não cria linha (pendente vira `desligado`). A oportunidade é lida **dentro** da transação, depois do `FOR UPDATE`. Linha que volta para `pendente` (de desligado, teste, desfeito, sem_ctwa_clid, expirado) começa com `tentativas = 0` e sem `proxima_tentativa_em` (decidido no PHP com o status lido). Na 1ª avaliação, o que já valia antes de `conversoes_inicio` vira `anterior` (final, nunca enviado, com o motivo): QualifiedLead de quem entrou numa etapa qualificada antes do início (histórico de etapas) ou, sem histórico, de oportunidade criada antes do início e sem passagem real para qualificado registrada na auditoria depois dele (chave `"qualificou": true` no `dados_json` de `oportunidade_editada`, gravada pela ficha só quando o campo muda de não-1 para 1; a ficha sempre manda o campo, mudado ou não); InitiateCheckout sem `orcamento_enviado_em` e Purchase sem `data_venda`/`fechado_em` de oportunidade criada antes do início. Eventos com data própria seguem o prazo normal (expiram se forem velhos).
    - `cron()`: trava própria `GET_LOCK('crm_conversoes')`; recupera `enviando` preso há mais de 10 min (volta à fila contando a tentativa); varredura das oportunidades alteradas desde a última (nunca antes de `conversoes_inicio`, até 500 por vez: lote incompleto → a próxima começa 10 min antes; lote cheio → cursor composto `conversoes_varredura_em` + `conversoes_varredura_id` = (atualizado_em, id) da última vista, sem prender em centenas de oportunidades com o mesmo `atualizado_em`), de todas as que têm pendente e das que têm `desligado` de evento ligado ainda no prazo; apaga o aviso de token/permissão se o token ou o dataset mudou (impressão digital); marca `expirado` (event_time mais velho que o prazo menos 1 h); com pausa por limite não chama; sem token/dataset/WABA não chama (aviso `config`, sem gastar tentativa); envia os pendentes vencidos (até 1.000 por execução) em lotes de 200, reservando cada linha como `enviando` antes do POST; prazo de 60 s e timeout de 30 s por chamada; um POST só começa se restarem pelo menos os 30 s inteiros (senão o lote fica na fila sem gastar tentativa; `MetaGraph` com `timeout_inteiro`).
    - Resultado: sucesso → `enviado` com a resposta (`events_received`, `messages`, `fbtrace_id`) e o payload; recusa por parâmetro num lote com mais de um evento → reenvia um a um para isolar o ruim; token/permissão/5xx/parâmetro/conexão → tentativa + 1, próxima em 5, 10, 20, 40 min, `falhou` na 5ª com a resposta gravada; limite (4, 17, 32, 613, 80000...) → não repete, não gasta tentativa e pausa (`conversoes_pausado_ate`, mínimo 15 min ou o tempo informado); prazo → volta à fila. Token e ID do dataset apagados de qualquer texto gravado; o log troca o ID do dataset por `{dataset}`. O aviso `conversoes_alerta` de token/permissão guarda `credencial` (16 caracteres de um SHA-256 do token + dataset, nunca o token) e some na próxima chamada aceita ou no cron seguinte à troca do token/dataset (só o cron apaga: a requisição web pode ler um `config.php` antigo do opcache por 2 s).
    - `reenviar($id)`: só `falhou` → pendente com tentativas zeradas e reavaliação (pode virar expirado/desfeito); o cron envia em até 5 min.
  - MetaGraph (Etapa 5) ganhou `post($caminho, $corpo, $op)`: credencial própria em `$op['cred']` (token, base, versão, rótulo), JSON no corpo, **POST nunca repetido dentro da chamada**, token no cabeçalho `Authorization: Bearer` e, com `token_no_corpo`, também no campo `access_token` do corpo (nunca na URL); `uso => false` não mexe no uso guardado dos anúncios. MetaGraphErro ganhou `metaMensagem` e `fbtrace`. `MetaAdsConfig::erroBase($base, $chave)` (a mesma regra de https/localhost do `graph_base`). GET da Etapa 5 sem mudança de comportamento (regressão 53/53).
  - ContatoService::excluirLgpd apaga `eventos_conversao` das oportunidades do contato (a FK é SET NULL e o payload tem o `ctwa_clid`). Os eventos que já chegaram à Meta não são apagados lá.
- **Controller:** ConversoesController (tela, código de teste, Reenviar, aba e salvar da configuração).
- **Telas:**
  - `/conversoes` (só gestor; item "Conversões" no menu só para gestor): filtros de período (padrão 30 dias, máximo 400, pela data do evento), evento e status; totais do período (enviados, falhos, sem ctwa_clid, expirados, na fila, enviando agora, leads de teste); selo "Enviando" com cor própria (`text-bg-primary`, azul-marinho da marca; "Pendente" segue `text-bg-info`); "Vendas de anúncio e objetivo das campanhas" (quantas vendas de anúncio fecharam em até 7 dias da conversa, quantas expiraram na fila, recomendação: QualifiedLead ou InitiateCheckout para planejados, Purchase só se a maioria couber no prazo); "Modo teste" com o `test_event_code`; lista (cartões no celular, tabela no computador) com oportunidade, evento, valor, status, tentativas, próxima tentativa, motivo, "Resposta da API" (texto escapado em `<details>`) e "Reenviar" nos que falharam; avisos de token, permissão, configuração incompleta, limite e modo teste.
  - Configurações > Conversões: liga/desliga e nome de cada evento (padrão ao lado; letras, números e sublinhado), versão da Graph API (padrão v27.0, própria), prazo (1 a 7 dias); dataset, token e WABA só como "preenchido/não preenchido"; aviso quando a Meta recusou um nome. Ao religar um evento, as oportunidades com linha `desligado` desse evento ainda no prazo (até 500; o resto pela varredura) são conferidas na hora e voltam para a fila; a mensagem diz quantas.
- **Regras implementadas:**
  - Sem `ctwa_clid` (orgânico, indicação, anúncio no Status): nada é enviado; a linha fica `sem_ctwa_clid` com o motivo. Se o `ctwa_clid` chegar depois (novo clique no mesmo anúncio, Etapa 4), a varredura reavalia e os eventos ainda no prazo passam a pendente.
  - Lead de teste (`is_teste`): nunca enviado em produção; com o código de teste preenchido, **todos** os eventos (inclusive os de leads de teste) vão com `test_event_code` (a documentação diz que esses eventos não são descartados: apagar o código depois de conferir).
  - Dados pessoais: só `ctwa_clid` e o ID da WABA (de Configurações > WhatsApp). Telefone, nome, e-mail e endereço nunca são enviados, nem com hash.
  - Nunca duas vezes: event_id único + reserva `enviando`; mover para trás e para frente reaproveita a mesma linha. Risco conhecido: resposta perdida (tempo esgotado ou queda) depois de a Meta receber leva a nova tentativa e pode duplicar (a Meta não deduplica Business Messaging); o `event_id` é enviado mesmo assim.

### Criado na Etapa 7 (painéis e metas)
- **Service:**
  - PainelFiltro: lê os filtros da URL (`periodo` hoje|7|30|90|mes|mes_anterior|personalizado, `de`, `ate`, `funil`, `linha`, `origem`, `campanha`, `coorte` lead|venda) e calcula o período anterior (hoje → ontem; 7/30/90/personalizado → os N dias logo antes; mês atual → mês anterior do dia 1 ao mesmo dia; mês anterior → o mês antes dele inteiro). Personalizado com no máximo 400 dias (`MAX_DIAS`); data inválida ou invertida volta para 30 dias com aviso. `where()` sempre aplica `excluido_em IS NULL`, `is_teste = 0` e `Acesso::escopoLeads('o')`. O filtro de linha usa `linha_principal_id`. O dia local nas consultas usa `DATE_ADD(col, INTERVAL off MINUTE)` com o deslocamento do fuso calculado uma vez por período (`minutosFuso`).
  - PainelCache: cache de 5 min (300 s) na tabela `painel_cache`, chave = SHA-256 de painel + versão (`v2`) + escopo dos leads (`gestor` ou `vendedor:ID`) + `Acesso::podeVerFinanceiro()` (`fin:1`/`fin:0`) + filtros. Apaga o cache (`limpar()`): Metas, meta de ROAS, preço por mensagem e, desde as correções, salvar/ordenar Listas (margem, nome e ativo das linhas/origens/motivos), salvar Funis e Etapas e ordenar etapas, salvar Horário comercial (fuso e prazo do alerta), salvar linha de campanha/conjunto/anúncio (Campanhas) e salvar Usuário (bloco por vendedor). Sem a tabela (migration não rodada) calcula sem cache. A tela mostra "Números calculados às HH:MM (atualizam a cada 5 min)".
  - PainelTrafego: indicadores com comparação ao período anterior, funil (anúncio → conversas → leads → qualificados → orçamentos → vendas), árvore campanha > conjunto > anúncio (com "Sem campanha" e "Sem conjunto identificado"), diário, por linha (rateio e margem) e qualidade da origem (% de leads sem campanha).
  - PainelAtendimento: tempo de 1ª resposta (média, mediana, % no prazo), sem resposta agora, alertas "Lead sem atendimento" do período, follow-ups atrasados agora, conversão, tempo até fechar (geral e por funil), faixas de tempo de resposta × taxa de fechamento, mapa de calor (dia × hora local das mensagens recebidas), motivos de perda e de não qualificação, etapas (alcance e tempo médio por `LEAD()` no histórico) e bloco por vendedor. `completarTemposResposta()` preenche `primeira_resposta_min` (minutos de expediente) que faltam, sem mexer em `atualizado_em`.
  - PainelInicio: vendas do mês (pela data da venda) contra a meta, conversas sem resposta e ROAS do mês (só gestor).
  - PainelFormato: formato brasileiro (moeda com espaço fixo depois de "R$", %, ROAS "2,35x" na tela, minutos, "1,0 dia"/"2,5 dias"), `plural()` ("1 venda", "2 vendas", "1.164 leads"), "—" para valor ausente/divisão por zero, variação com seta + texto + leitura (bom/ruim), CSV (número puro com vírgula decimal, sem "R$" e sem "x"; vazio quando não há valor).
- **Controller:** PaineisController (`trafego`, `atendimento`, `csvTrafego`, `csvAtendimento`, `dadosAba`, `salvarMeta`, `apagarMeta`, `salvarConfig`). ConfiguracoesController ganhou a aba `metas` ("Metas e painéis"). PaginaController::inicio usa PainelInicio com cache.
- **Ganchos:** `Eventos` e `AnotacaoRepository` chamam `PainelAtendimento::completarUm($id)` logo depois de marcar a 1ª resposta; o cron completa o que faltar.
- **Telas:**
  - `/painel/trafego` (gestor e vendedor): filtros em uma linha acima (período, coorte, funil, linha, origem, campanha); aviso de leads sem origem de anúncio; cartões com variação; funil (lista em texto + gráfico de barras horizontais); tabela de campanhas com expandir conjunto/anúncio e ordenar; diário em dois gráficos (investimento em barras; qualificados e vendas em linhas) com o mesmo eixo de dias e tabela em `<details>`; tabela por linha. Cada tabela tem "Exportar CSV".
  - `/painel/atendimento` (gestor e vendedor): cartões, faixas (gráfico + tabela), mapa de calor (tabela com número escrito e cor sequencial), motivos (gráfico + tabela), etapas e "Como cada vendedor atende?" (só gestor e só com mais de 1 usuário ativo).
  - Início: "Resultado de <mês>" com barras de meta (quantidade e valor), ROAS do mês com destaque pela meta (gestor) e conversas sem resposta.
  - Configurações > Metas e painéis (só gestor): meta da loja por mês (quantidade e valor; vazio = sem meta), lista com Editar/Apagar (com confirmação), meta de ROAS (destaque verde/vermelho), preço por mensagem do WhatsApp (estimativa de custo) e margens por linha (editadas em Configurações > Listas).
- **Perfis:** o vendedor vê só os próprios leads (escopo da Etapa 2) e nunca vê investimento, custo por lead/qualificado/orçamento/venda, ROAS, ROAS sobre margem, conversas da Meta nem o bloco por vendedor (o servidor nem calcula; o CSV também não tem). Meta da loja só para o gestor; o vendedor vê só a meta individual dele (`metas.usuario_id`), que ainda não tem tela de cadastro.
- **Gráficos:** Chart.js **4.6.3** (`chart.umd.min.js`) pelo jsDelivr com SRI `sha384-15+MaZPOQzB6LgzespevqKOM2SRE6r5627BhWsFOtm0OQQS0adbw35Gsmt3mxPVE`, carregado só quando a view pede `usaChart`. Fontes: https://registry.npmjs.org/chart.js e https://www.jsdelivr.com/package/npm/chart.js. Dados no `<script type="application/json" id="dadosPainel">` (sem script inline; CSP sem mudança). Cores: série 1 #2f5f94, série 2 #c77f00 (validadas para daltonismo e contraste), sequencial do mapa de calor em 6 tons de azul (#dbe6f3 → #1f3a5f); nunca dois eixos; legenda só com 2+ séries; todo gráfico tem `role="img"` + tabela com os números; respeita `prefers-reduced-motion`.
- **Regras implementadas:**
  - Venda = etapa tipo `ganho` + `data_venda` preenchida + `cancelado_em` vazio. Leads de teste e vendas canceladas nunca entram.
  - Coorte "por data do lead" (padrão): tudo pelo `criado_em`. "Por data da venda": vendas pela `data_venda` e orçamentos pelo `orcamento_enviado_em`; leads e qualificados continuam pelo `criado_em`. Isso vale para os cartões (vendas, faturamento, ticket, custos, ROAS), a tabela por campanha, o diário e a tabela por linha.
  - (Correção) Funil (leads → qualificados → orçamentos → vendas) e taxas de passagem, e o cartão "Conversão lead → venda" do atendimento: **sempre pela coorte do lead** (leads criados no período e até onde chegaram), nas duas leituras; na leitura "por data da venda" a tela diz "Funil e taxas sempre pela data do lead" e o cartão "(sempre pela data do lead)". O CSV do funil ganhou a coluna "Observação".
  - (Correção) "Conversas (Meta)" é outra fonte: a taxa conversas → leads mostra "—" com "(fontes diferentes)" quando passa de 100%, e "—" com "(conversas sem o filtro de funil ou origem)" quando esse filtro está ativo.
  - (Correção) Filtro de funil ou de origem ativo (`PainelTrafego::filtroSemInvestimento`): custo por lead qualificado, custo por orçamento, custo por venda, ROAS e ROAS sobre margem ficam "—" nos cartões, na tabela por campanha (todos os níveis e total, sem destaque de meta), na tabela por linha e vazios nos CSV (indicadores com o motivo na observação; campanhas e linhas com uma linha "Observação: ..." no fim). Aviso amarelo explica por quê. Investimento e conversas continuam aparecendo, com a nota "total da Meta, sem o filtro de funil ou origem". O filtro de linha não tira os custos (o investimento acompanha a linha).
  - De anúncio = `oportunidades.campanha_id` preenchido. Custos e ROAS usam só o que é de anúncio: investimento ÷ (qualificados, orçamentos ou vendas de anúncio); ROAS = faturamento de anúncio ÷ investimento. Investimento = soma do nível `anuncio` de `meta_insights_diarios`; a linha do investimento = linha do anúncio, senão do conjunto, senão da campanha.
  - Rateio por linha: venda com ambientes é dividida pela proporção do valor de cada ambiente; venda sem ambiente vai inteira para a linha principal. Margem % vem de `listas.margem_percentual`; ROAS sobre margem = ROAS × margem ÷ 100; margem vazia mostra "—".
  - Tempo de resposta em minutos de horário comercial (Configurações > Horário), via `Expediente::minutosEntre`. Faixas: até 10, até 30, até 120 e mais de 120 min. "% no prazo" = respondidos em até 10 min ÷ respondidos.
  - "—" sempre que o divisor é zero ou falta dado; variação "Aumento: antes era 0" quando o período anterior é 0.
  - (Correção) Valores dos cartões nunca quebram no meio (`white-space: nowrap`); valor com mais de 12 caracteres (moeda de 7 ou 8 dígitos) ganha `cartao-valor-longo`, que reduz a fonte pela largura do cartão (`container-type: inline-size` + `min(1.5rem, 10.5cqi)`; 1,2rem no celular). Vale para os cartões dos painéis e do Início.
  - (Correção) Notas no plural certo ("1 venda de 6 leads", "2 vendas", "1 lead respondido") e números com separador de milhar.
  - (Correção) A linha de horário dos filtros mostra o nome amigável do fuso (`ConfiguracoesController::rotuloFuso`: "Horário de Brasília", "Horário de Manaus", "Horário de Fernando de Noronha"...; fora da lista, "Horário da loja"), nunca o identificador técnico.
  - CSV: `;`, UTF-8 com BOM, proteção contra fórmula (`LeadsController::celula`), mesmos filtros e perfil da tela; registra `painel_exportado` na auditoria.
  - Consultas agregadas no SQL (GROUP BY, mediana com ORDER BY + LIMIT/OFFSET, `LEAD()` para o tempo nas etapas), sem laço PHP por lead.

### Criado na Etapa 8 (backup, manutenção, Saúde do sistema, segurança e documentação)
- **Agendador (`app/src/Service/Agendador.php`):** na Hostinger existe **um único cron** (`run.php` a cada 5 min). O agendador decide o que roda no fuso fixo **America/Sao_Paulo** (`Agendador::FUSO`), sem depender do fuso do servidor: backup às 3h (`HORA_BACKUP`), limpeza às 4h (`HORA_LIMPEZA`), insights da Meta às 6h e releituras (MetaSync usa `Agendador::agora()`), estrutura da Meta a cada 6 h, resumo por e-mail às 7h30 (Automacoes usa `Agendador::agora()/hoje()`). Rotina diária: roda na primeira execução a partir do horário, uma vez por dia (`agenda_<rotina>_dia`), grava `agenda_<rotina>_em` (UTC) e `agenda_<rotina>_tentativa_em`; falha tenta de novo após 1 h. Testado com o servidor em UTC, Asia/Tokyo e America/Los_Angeles: mesmo resultado.
- **Backup:** `BackupExecucao::executar()` (trava flock `storage/backup.lock` + `GET_LOCK('crm_backup')`), chamado pelo `run.php` às 3h, por último, e por `app/cron/backup.php` para rodar à mão (conta como o backup do dia). Sem cron próprio no hPanel.
- **Restauração:** `app/cron/restaurar.php --arquivo=CAMINHO --conferir` (só confere) ou `--confirmo` (restaura); `--banco=NOME` restaura em outro banco. Confere o arquivo inteiro antes de executar: assinatura gzip (1f 8b), cabeçalho e rodapé do formato, comandos só da lista permitida (SET fixos, DROP TABLE IF EXISTS, CREATE TABLE, INSERT INTO) e um comando por linha (`;` fora de aspas recusa o arquivo). Instruções no topo do arquivo.
- **Service:**
  - Backup: dump em PHP puro via PDO (sem exec/mysqldump), retrato consistente (`START TRANSACTION WITH CONSISTENT SNAPSHOT`), INSERTs em lotes de até 500 linhas ou 1 MB, binário em hexadecimal, colunas geradas de fora, gravação em streaming com gzopen num `.parcial` conferido antes de virar definitivo. Pacote `.zip` (ou `.tar.gz` em PHP puro sem ZipArchive) de `app/storage/midia` e `app/storage/propostas`. Pasta `app/storage/backups/` (0700, arquivos 0600, `.htaccess` negando tudo). Nomes `crm-banco-AAAA-MM-DD.sql.gz` e `crm-arquivos-AAAA-MM-DD.zip` (data no fuso da loja; rodar de novo no dia substitui). Rotação de 14 dias só em arquivos com esse padrão, sem seguir links, e só depois de um backup do banco bem-sucedido. Grava `backup_ultima_execucao`, `backup_ultimo_ok_em`, `backup_resultado` (sem dado pessoal).
  - Manutencao: limpeza diária às 4h (agendador), em lotes de 5.000 repetidos até acabar ou 60 s: `webhook_log` processado (1 ou 2) com mais de 30 dias (todas as origens), `mensagem_status` com mais de 90 dias, notificações lidas há mais de 90 dias, `storage/logs/app-AAAA-MM-DD.log` e `emails.log` sem alteração há mais de 30 dias. Grava `manutencao_ultima_execucao` e `manutencao_ultimo_resultado`. `WhatsappWebhook::limparAntigos()` passou a chamar a regra geral; a limpeza de notificações saiu de `Automacoes::executar()`.
  - SaudeSistema: dados da aba Saúde, só leitura do que o sistema já grava (não chama a Meta e não mostra token nem parte dele).
- **Tela:** Configurações > **Saúde do sistema** (`/configuracoes?aba=saude`, só gestor): quadro "Agenda das rotinas (horário de Brasília)" com a última execução de cada rotina; rotinas (cron parado com mais de 15 min, limpeza atrasada com mais de 26 h, backup atrasado com mais de 26 h, Anúncios Meta, Conversões), webhook do WhatsApp (último aviso, fila, erros), eventos de conversão com falha (link para `/conversoes?status=falhou`), tokens (preenchido, último teste; validade "não verificada pelo sistema"), espaço (banco pelo information_schema, 5 maiores tabelas, mídia, propostas, backups, logs) e backups guardados. Resumo vermelho/amarelo no topo. A faixa de abas de Configurações rola sozinha até a aba ativa (`app.js`, só a faixa, nunca a página).
- **Segurança (revisão 02, relatório em `docs/RELATORIO_SEGURANCA.md`):**
  - `TarefaRepository::escopo`: o vendedor só vê tarefa sem lead ou de lead que é dele hoje (lead que passou para outro vendedor some para o anterior; concluir/reabrir dá 404). A mesma regra vale em `PainelAtendimento::followupsAtrasados` (correção do squad 09).
  - `ContatoRepository::cidades`: com o escopo do vendedor.
  - `install.php` confere também a extensão zlib (exigida pelo backup).
- **Documentação:** `README.md` (novo), `docs/GUIA_PUBLICACAO_HOSTINGER.md` (item 1, só escrito), `docs/MANUAL_USUARIO.md` (1 página para a equipe), `docs/RELATORIO_SEGURANCA.md`, `docs/RESSALVAS_PORTAO_ETAPA8.md`.

### Criado na Etapa 9 (pós-venda e agenda; SRI; troca de vendedor)
- **Tabelas (migration 011):** `compromissos`, `pedidos` e `assistencias` já existiam desde a 001; ganharam as colunas que faltavam. Tabela nova `historico_responsavel`. Configurações `posvenda_link_google` (vazio) e `posvenda_inicio` (UTC da migration). Detalhe em "Migrations depois da 001".
- **Repository:**
  - CompromissoRepository: tipos `visita` (Visita ao showroom), `medicao`, `apresentacao` (Apresentação de projeto), `entrega`, `montagem`, `assistencia`; status `agendado`, `realizado`, `nao_compareceu`, `cancelado`; duração padrão 60 min. `noPeriodo`, `daOportunidade`, `conflitos` (mesmo responsável, status agendado, horários que se cruzam; fim exclusivo: 14h–15h não conflita com 15h–16h), `responsaveis`, `enderecoDoContato`. Cada linha traz `em_conflito` (selo "Conflito de horário").
  - PedidoRepository: status `contrato` → `em_producao` → `pronto` → `entregue` → `montado` → `concluido`; alerta de prazo com 7 dias (`DIAS_ALERTA_PRAZO`); `situacaoPrazo` (atrasado = prazo passou e ainda não entregue; prazo próximo = até 7 dias e ainda em Contrato ou Em produção). Assistência: tipos `peca_faltando`, `ajuste`, `avaria`, `outro`; status `aberta`, `agendada`, `resolvida`.
  - TarefaRepository: tipos novos `confirmacao` (Confirmar compromisso) e `pos_venda` (Pós-venda); `reativarAutomatica` (reabre uma automática que o próprio sistema cancelou, só pela chave e só se não foi concluída).
- **Service:**
  - PosVenda: venda (etapa `ganho`) cria o pedido (um por oportunidade, chave única) só se `fechado_em` ≥ `posvenda_inicio`; venda desfeita ou cancelada marca `pedidos.cancelado_em` (não apaga) e cancela as tarefas de pós-montagem (e, desde o ajuste, os compromissos futuros: ver "Venda desfeita"); venda refeita reativa o mesmo pedido. `mudarStatus` (transação com FOR UPDATE; Entregue e depois sem data usam a data de hoje; Montado grava `montado_em`). Pós-montagem: 3 tarefas `posmont:{pedido}:{nps|google|foto}` para o vendedor do lead, vencendo às 9h (horário da loja) do dia seguinte à montagem; não cria a do que já está registrado no pedido; pedido que volta de Montado cancela as pendentes e, montado de novo, elas reabrem. Registrar NPS / avaliação pedida / foto pedida no pedido conclui a tarefa pendente; concluir a tarefa "Pedir avaliação" ou "Pedir foto" marca o pedido. Confirmação de compromisso: tarefa `comp_conf:{id}:{início}` tipo `confirmacao` para o vendedor do lead, às 9h do dia anterior (ou na hora, se já passou), só para compromisso agendado, com lead e no futuro; remarcar troca a tarefa, cancelar cancela; voltar ao horário anterior ou reagendar o cancelado reabre a mesma tarefa (revisão 02). `executar()` (cron) e `alertasPedidos()`.
  - PainelPosVenda: dados do `/painel/posvenda` e `naoComparecimento()` (usado no painel de atendimento).
  - Automacoes: a recompra (+180 dias, configurável) passa a contar da **data de montagem** quando há pedido (chave `recompra:{op}:m{data}`; só existe com o pedido em Montado ou Concluído); sem pedido (vendas antigas) continua pela data da venda (chave da Etapa 3). Recompra cancelada pelo sistema reabre quando a situação volta (venda refeita, pedido montado de novo).
  - OportunidadeService::trocarVendedor (ver "Troca de vendedor").
  - PainelAtendimento: cartão novo "Não comparecimento (agenda)" = não compareceu ÷ (realizado + não compareceu), compromissos com lead, pelo horário do compromisso no período.
  - PainelCache: versão da chave `v3` (o cache antigo não é reaproveitado). PainelFormato: formato `nps` (1 casa).
- **Controller:** AgendaController (`index`, `salvar`, `status`), PedidosController (`index`, `ver`, `salvar`, `status`, `posMontagem`, `criar`, `abrirAssistencia`, `resolverAssistencia`, `reabrirAssistencia`), OportunidadesController::trocarVendedor, PaineisController::posvenda, ConfiguracoesController (aba `posvenda`, `salvarPosVenda`). TarefasController::concluir chama `PosVenda::aoConcluirTarefa`.
- **Telas:**
  - `/agenda`: semana (7 colunas a partir de 1200 px; lista por dia no celular) e mês (grade no computador, lista no celular); filtros por responsável e tipo; cor por tipo sempre com o nome escrito (visita #2f5f94, medição #8a5a00, apresentação #6f42c1, entrega #1f7a4d, montagem #b02a37, assistência #495057); cliente, responsável e endereço em cada compromisso; Editar, Realizado / Não compareceu (só depois do horário de início) e Cancelar.
  - Modal de compromisso (partial `compromisso_modal.php`, em todas as telas logadas, `agenda.js`): aberto pela agenda, pelo cartão do Kanban (botão novo), pela ficha (aba "Agenda e pedido") e pelo pedido (agendar entrega, montagem, assistência). Fim vazio = início + 1 h; endereço vazio = endereço do contato; responsável vazio = vendedor do lead (ou quem cria). Conflito: aviso com a lista do que já está marcado e o botão "Agendar mesmo assim".
  - `/pedidos`: Kanban por status (arrastar pela alça ou "Mover para…"), busca, faixa de alertas (atrasados e prazo em até 7 dias) e assistências em aberto.
  - `/pedidos/{id}`: status, dados (número, data do contrato, prazo prometido, data de entrega, data de montagem, montador, observação), pós-montagem (NPS 0–10, avaliação pedida/recebida, foto pedida/recebida, link do Google com "Copiar link"), agenda do pedido e assistências (abrir, agendar, resolver, reabrir).
  - Ficha da oportunidade: bloco "Responsável" (troca só para o gestor) e aba "Agenda e pedido" (compromissos com botões, link do pedido ou "Criar pedido" para venda anterior à Etapa 9). A linha do tempo mostra as trocas de responsável.
  - `/painel/posvenda` (gestor e vendedor): pedidos por status (gráfico + tabela), entregas no prazo %, pedidos atrasados agora, prazo em até 7 dias sem Pronto, assistências abertas, tempo médio de resolução, NPS médio, avaliações no Google pedidas × recebidas. Sem valores em reais e sem CSV.
  - Configurações > **Pós-venda** (só gestor): link de avaliação do Google (só https, sem usuário/senha na URL).
  - Menu: Agenda (bi-calendar3), Pedidos (bi-box-seam), Painel de pós-venda (bi-clipboard-check).
- **Perfis:** o vendedor vê agenda, pedidos e assistências só dos leads que são dele hoje (`Acesso::escopoCompromissos`, `Acesso::escopoPedidos`); compromisso sem lead, só os que têm ele como responsável. O aviso de conflito mostra o nome do cliente do outro compromisso só se o usuário enxerga esse lead. Nada financeiro novo para o vendedor.
- **Troca de vendedor (decisão da usuária):** só o gestor, pela ficha (POST `/oportunidades/{id}/vendedor`, com confirmação). Numa transação: muda `vendedor_id` (e as conversas, como `OportunidadeRepository::atualizar` já fazia); **só as tarefas pendentes do lead atribuídas ao vendedor anterior** passam para o novo responsável (ajuste da usuária, 08/12/2026: tarefas do gestor, de outros usuários e sem responsável continuam com quem estavam); compromissos **agendados e futuros** cujo responsável era o vendedor anterior passam para o novo (os de outras pessoas ficam); avisos do sino do vendedor anterior sobre esse lead são apagados (mostram o nome do cliente). Tarefas concluídas, anotações, histórico e conversas ficam como estão e o novo responsável vê tudo. Grava `historico_responsavel` (de, para, quem fez, quantas tarefas e compromissos passaram; a linha do tempo da ficha mostra as duas contagens) e a auditoria `vendedor_trocado` (mesmas contagens). Escopo das tarefas (`Acesso::escopoTarefas`, usado por `TarefaRepository::escopo` e `PainelAtendimento::followupsAtrasados`): o vendedor vê as tarefas sem lead atribuídas a ele e todas as tarefas dos leads que são dele hoje; o vendedor anterior perde a ficha, a conversa, as tarefas, os compromissos e o pedido do lead (404).
- **Venda desfeita (ajuste da usuária, 08/12/2026):** o pedido é cancelado sempre que a oportunidade sai da etapa do tipo `ganho` para qualquer outra (tipos `aberta`, `perdido`, `nao_qualificado` ou `cancelado`), pelo Kanban, pela ficha, pela conversa ou pelo cron (`PosVenda::aoAtualizarOportunidade`). Junto, numa transação com o pedido travado (`PosVenda::cancelarPedidoDaVenda`):
  - Compromissos cancelados (`PosVenda::compromissosDaVenda`): só os **agendados e futuros** com `pedido_id` do pedido, os das assistências do pedido e, da mesma oportunidade, os de tipo entrega, montagem, medição e assistência. Passados e os que já não estão agendados ficam como estão (visita ao showroom e apresentação da mesma oportunidade também ficam). Grava `status = cancelado`, `status_em`, `status_por` (quem moveu; vazio no cron) e `status_motivo` (migration 012), ex.: "Venda desfeita: a oportunidade foi para a etapa "Negociação"." ou "Venda cancelada em 08/12/2026 (motivo: Desistência).". O motivo aparece no compromisso cancelado (ficha e pedido). As tarefas de confirmação desses compromissos são canceladas (`confirmacaoDoCompromisso`) e a assistência volta de Agendada para Aberta. Auditoria `pedido_cancelado` (status do pedido, ids dos compromissos, tarefa) e `compromisso_status` com `motivo: venda_desfeita`.
  - Tarefa "Avisar cliente e montador do cancelamento" (tipo `pos_venda`, automação `venda_desfeita`, chave `venda_desfeita:{pedido}:{horário do cancelamento}`): uma por cancelamento (cron e tela não duplicam; desfazer de novo depois de refazer a venda cria outra), para o **vendedor do lead** (mesma decisão da confirmação: não existe perfil "atendente"), vencendo na hora; a descrição traz o motivo, os compromissos cancelados (tipo, data e hora) e o montador do pedido (ou "Nenhum montador registrado").
  - Aviso antes de desfazer: com o pedido em `em_producao` (Em produção) ou `pronto` (Pronto), `POST /oportunidades/{id}/mover` sem `confirmado: 1` responde **409** `{ok:false, erro: <aviso>, confirmar:true}` e não grava nada (conferido dentro da transação, com o pedido travado). A tela (`oportunidades.js`, modal `#modalDesfazerVenda` em `partials/modal_mover.php`) mostra o aviso com o status do pedido e quantos compromissos futuros serão cancelados; "Voltar sem desfazer" (foco inicial, também Esc) devolve o cartão/seletor; "Sim, desfazer a venda" reenvia com `confirmado: 1`. Vale para qualquer perfil que pode mover a oportunidade. Em Contrato não há aviso.
  - Venda refeita reativa o pedido como antes; **os compromissos cancelados não voltam sozinhos** (são agendados de novo) e a tarefa de aviso já criada continua como está.
  - Revisão 02 dos ajustes: Configurações não deixa trocar o tipo de uma etapa de ou para "Ganho (venda)" enquanto ela tiver oportunidades (`FunilService::erroAoAlterarEtapa`; antes, trocar "Venda fechada" para Aberta desfazia as vendas em lote pelo cron, sem a confirmação). O cron (`PosVenda::executar`) termina a venda desfeita cujo pedido ficou ativo (automação depois de mover falhou e a oportunidade voltou para etapa aberta, sem `fechado_em`).
- **SRI (item A):** os 5 arquivos do CDN (`bootstrap.min.css` e `bootstrap.bundle.min.js` 5.3.9, `bootstrap-icons.min.css` 1.13.2, `Sortable.min.js` 1.15.7, `chart.umd.min.js` 4.6.3) têm `integrity` + `crossorigin="anonymous"` em `partials/head.php`, `partials/scripts.php` e `install.php`. Os hashes foram conferidos contra os pacotes oficiais do registro npm (o sha512 de cada .tgz bate com o `dist.integrity` do registro; depois, sha384 do arquivo exato): todos iguais aos que o código já usava. Fontes: https://registry.npmjs.org/bootstrap/5.3.9, https://registry.npmjs.org/bootstrap-icons/1.13.2, https://registry.npmjs.org/sortablejs/1.15.7, https://registry.npmjs.org/chart.js/4.6.3 (e os .tgz em `https://registry.npmjs.org/<pacote>/-/<pacote>-<versão>.tgz`). O jsDelivr, o unpkg e os sites do Bootstrap estavam bloqueados nesta cópia (CONNECT 403); a conferência byte a byte com o arquivo do jsDelivr fica para a publicação. As fontes .woff2 carregadas pelo CSS não aceitam SRI. Evidência: `crm-etapa9/testes/construcao/sri_verificacao.md`.

## Rotas
- **Públicas:** GET/POST `/login`, GET/POST `/esqueci-senha`, GET/POST `/redefinir-senha?token=`.
- **Com login:**
  - POST `/sair`
  - GET `/`: Início (Etapa 7: resultado do mês contra a meta, ROAS do mês para o gestor, conversas sem resposta)
  - GET/POST `/conta/senha`
  - **Etapa 2:**
    - GET `/contatos`, `/contatos/novo`, `/contatos/{id}`, `/contatos/buscar?q=` (JSON); POST `/contatos/salvar`
    - POST `/contatos/mesclar` e `/contatos/{id}/excluir-lgpd` (só gestor; LGPD exige digitar EXCLUIR)
    - POST `/oportunidades/criar` (modal; 409 com `oportunidade_id` quando o WhatsApp já tem oportunidade aberta)
    - GET `/oportunidades/{id}` (página) ou `?parcial=1` (HTML do painel lateral)
    - POST `/oportunidades/{id}/dados`, `/ambientes/salvar`, `/ambientes/apagar`, `/propostas/salvar` (multipart), `/anotacoes`
    - POST JSON `/oportunidades/{id}/mover` `{etapa_id, extras, confirmado?}` → `{ok, cartao}` ou 422 `{erro, exige}`; 409 `{erro, confirmar: true}` ao desfazer a venda com o pedido Em produção ou Pronto sem `confirmado: 1` (ajuste da Etapa 9)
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
  - **Etapa 5 (só gestor; vendedor recebe 403):**
    - GET `/campanhas?de=&ate=&status=todos|ativos|pausados|arquivados|sem_dados|com_gasto&p=` (p = página dos leads sem origem)
    - POST `/campanhas/salvar` (nivel campanha|conjunto|anuncio, id, linha_id, frase_inicial só na campanha, voltar)
    - POST `/campanhas/sincronizar` (estrutura + insights da janela de recuperação, em lotes de 7 dias, prazo de 240 s)
    - POST `/campanhas/carga/iniciar` (dias), POST JSON `/campanhas/carga/lote` (um lote; a tela chama em sequência), POST `/campanhas/carga/cancelar`
    - POST `/configuracoes/meta/salvar` e `/configuracoes/meta/testar`; GET `/configuracoes?aba=meta`
    - POST `/oportunidades/{id}/atribuicao` também é usado pela lista "Leads sem origem" (com `voltar`)
  - **Etapa 6 (só gestor; vendedor recebe 403):**
    - GET `/conversoes?de=&ate=&evento=lead|qualificado|orcamento|venda|cancelamento&status=&p=`
    - POST `/conversoes/teste` (`test_event_code`; vazio = produção), POST `/conversoes/{id}/reenviar` (só `falhou`; não chama a Meta)
    - POST `/configuracoes/conversoes/salvar` (ativo_*/nome_* por evento, versao, prazo_dias); GET `/configuracoes?aba=conversoes`
  - **Etapa 7:**
    - GET `/painel/trafego?periodo=&de=&ate=&coorte=&funil=&linha=&origem=&campanha=` e GET `/painel/trafego/csv?tabela=indicadores|funil|campanhas|diario|linhas` (+ os mesmos filtros)
    - GET `/painel/atendimento?...` e GET `/painel/atendimento/csv?tabela=indicadores|faixas|calor|perda|nao_qualificado|etapas|vendedores`
    - Só gestor: POST `/configuracoes/metas/salvar` (mes, qtd, valor), POST `/configuracoes/metas/apagar` (mes no corpo), POST `/configuracoes/paineis/salvar` (meta de ROAS, preço por mensagem); GET `/configuracoes?aba=metas`
  - **Etapa 9:**
    - GET `/agenda?vista=semana|mes&data=AAAA-MM-DD&responsavel=&tipo=`; POST `/agenda/salvar` (id, oportunidade_id, pedido_id, assistencia_id, tipo, inicio, fim, responsavel, endereco, observacao, status na edição, confirmar=1; 409 `{confirmar: true}` no conflito); POST `/agenda/{id}/status` (realizado, nao_compareceu, cancelado, agendado)
    - GET `/pedidos?q=`, `/pedidos/{id}`; POST `/pedidos/{id}/salvar`, `/pedidos/{id}/status` (formulário ou JSON `{status}` do Kanban), `/pedidos/{id}/pos-montagem`, `/pedidos/{id}/assistencias`; POST `/assistencias/{id}/resolver` e `/assistencias/{id}/reabrir`; POST `/oportunidades/{id}/pedido` (venda anterior à Etapa 9)
    - GET `/painel/posvenda?periodo=&de=&ate=&funil=&linha=&origem=`
    - Só gestor: POST `/oportunidades/{id}/vendedor` (troca de responsável), POST `/configuracoes/posvenda/salvar`; GET `/configuracoes?aba=posvenda`
- **Só gestor:**
  - GET `/configuracoes?aba=funis|listas|horario|empresa|automacoes|whatsapp|meta|conversoes|metas`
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

- `007_meta_marketing.sql` (Etapa 5):
  - `meta_campanhas`: `effective_status` (índice), `atualizado_meta_em`, `visto_em`. `meta_conjuntos` e `meta_anuncios`: `effective_status`, `visto_em`.
  - `meta_insights_diarios`: `campanha_id`, `conjunto_id` (pais do objeto), índices `idx_minsights_nivel_data (nivel, data, objeto_id)` e `idx_minsights_campanha (nivel, campanha_id, data)`.
  - `oportunidades`: índice `idx_oport_campanha_criado (campanha_id, criado_em)`.
  - Tabela `meta_sync_execucoes` (tipo estrutura/insights/carga/atribuicao/teste, origem cron/botão, período, ok, resumo, erro, erro_codigo, usuário, início e fim).
  - Configurações `meta_ads_conta_id` (act_3131376827060493), `meta_ads_graph_versao` (v27.0), `meta_ads_action_conversa`. Chaves gravadas pelo sistema: `meta_ads_estrutura_ok_em`, `meta_ads_insights_dia`, `meta_ads_*_tentativa_em`, `meta_ads_alerta`, `meta_ads_ultimo_erro`, `meta_ads_pausado_ate`, `meta_ads_uso`, `meta_ads_conferencia`, `meta_ads_status_token`, `meta_ads_carga`, `meta_ads_nao_encontrados`.
- `008_meta_cobertura.sql` (correções da Etapa 5): tabela `meta_insights_dias` (data, lido_em) com os dias lidos com sucesso, preenchida com os períodos das sincronizações de insights e da carga que já terminaram bem; chave `meta_ads_insights_ok_ate` (copiada de `meta_ads_insights_dia`). Chaves novas gravadas pelo sistema: `meta_ads_insights_ok_ate`, `meta_ads_releitura` ("AAAA-MM-DD H" do último horário de releitura feito).

- `009_conversoes.sql` (Etapa 6): `eventos_conversao.status` vira VARCHAR(20) (pendente, enviando, enviado, falhou, sem_ctwa_clid, expirado, teste, desfeito, desligado; e `anterior`, das correções, sem migration nova); colunas novas `chave`, `event_time` (UTC), `motivo`, `proxima_tentativa_em`, `ultima_tentativa_em`, `test_event_code`; índices `idx_eventos_fila (status, proxima_tentativa_em)`, `idx_eventos_criado`, `idx_eventos_chave (chave, status)`. Configurações `conversoes_eventos` (JSON do mapa), `conversoes_graph_versao` (v27.0), `conversoes_prazo_dias` (7), `conversoes_test_event_code` (vazio), `conversoes_inicio` (UTC da migration; a varredura nunca olha antes). Chaves gravadas pelo sistema: `conversoes_varredura_em`, `conversoes_varredura_id` (correções; vazio fora do cursor), `conversoes_alerta`, `conversoes_pausado_ate`, `conversoes_ultimo_envio`.

- `010_paineis.sql` (Etapa 7): tabela `painel_cache` (chave CHAR(64), valor MEDIUMTEXT, expira_em UTC, índice `idx_painel_cache_expira`); índices `oportunidades.idx_oport_painel_orcamento (orcamento_enviado_em, is_teste, excluido_em)`, `mensagens.idx_msg_dir_enviada (direcao, enviada_em)` e `notificacoes.idx_notif_tipo_criado (tipo, criado_em)`; configurações `painel_meta_roas` e `painel_whatsapp_preco_msg`, vazias (decisões da usuária). Leads e vendas usam os índices da 001 (`idx_oport_criado`, `idx_oport_data_venda`), escolhidos pelo EXPLAIN. Testada numa base vazia (001 a 010 aplicadas, segunda execução sem pendências).

- `011_posvenda_agenda.sql` (Etapa 9):
  - `compromissos`: `pedido_id`, `assistencia_id`, `criado_por`, `status_em` (UTC), `status_por` (FKs SET NULL); índices `idx_comp_status_inicio`, `idx_comp_pedido`, `idx_comp_assistencia`.
  - `pedidos`: chave única `uq_pedidos_oportunidade` (um pedido por oportunidade), `cancelado_em`, `montado_em`, `nps_em`, `avaliacao_pedida_em`, `avaliacao_google_recebida`, `avaliacao_recebida_em`, `foto_ambiente_pedida`, `foto_recebida_em`, `observacao`; índices `idx_pedidos_entrega`, `idx_pedidos_nps_em`.
  - `assistencias`: `tipo` (padrão `outro`), `resolucao`, `aberta_por`, `resolvida_por`; índice `idx_assist_resolvida`.
  - Tabela `historico_responsavel` (oportunidade CASCADE; vendedor_de, vendedor_para, usuario_id SET NULL; tarefas_movidas, compromissos_movidos, criado_em).
  - Configurações `posvenda_link_google` (vazio) e `posvenda_inicio` (UTC da migration; na cópia local, 2026-12-08 12:37:13).
  - Aplicada na cópia local; a segunda execução respondeu "Nenhuma migration pendente". **Antes de rodar na Hostinger:** a chave única falha se já houver dois pedidos da mesma oportunidade (a tabela `pedidos` não tinha tela antes da Etapa 9, então deve estar vazia; conferir com `SELECT oportunidade_id, COUNT(*) FROM pedidos GROUP BY 1 HAVING COUNT(*) > 1`).

- `012_compromisso_motivo.sql` (ajuste da Etapa 9, venda desfeita): `compromissos.status_motivo` VARCHAR(255) NULL (por que o sistema mudou o status; `ADD COLUMN IF NOT EXISTS`). Coluna própria em vez da observação, porque a observação é texto livre da equipe, regravado ao editar o compromisso. Mudança manual de status pela agenda limpa o motivo. Aplicada na cópia local (base existente, 001 a 011): a segunda execução respondeu "Nenhuma migration pendente". Na Hostinger, roda depois da 011, sem conferência prévia.

## Crons
- `app/cron/migrate.php`: aplica migrations pendentes. Uso pela linha de comando: `php .../app/cron/migrate.php`. Não precisa ficar agendado.
- `app/cron/run.php` (Etapa 3): **agendar no hPanel a cada 5 minutos**: `*/5 * * * * /usr/bin/php /home/USUARIO/domains/DOMINIO/app/cron/run.php` (conferir o caminho do PHP 8.3 no hPanel). Só roda pela linha de comando (403 pela web), tem trava contra duas execuções ao mesmo tempo e grava `cron_ultima_execucao`, mostrada em Configurações > Automações.
- Na Etapa 4 o mesmo `run.php` também processa o `webhook_log` pendente (quando o servidor não tem `litespeed_finish_request`/`fastcgi_finish_request`, ou quando o processamento falhou), baixa mídias pendentes, expira e aplica a retenção de mídia, avisa o espaço usado e limpa `webhook_log` (processados > 30 dias) e `mensagem_status` (> 90 dias). Cada parte tem try/catch próprio. Desde 08/12/2026 também marca como "falhou" as mensagens presas em "enviando" há mais de 10 min; e é o cron que baixa as mídias além da primeira de cada aviso.

- **Etapa 5:** o mesmo `run.php` chama `MetaSync::cron()` **depois de soltar a trava `crm_cron_run` e o flock** (não precisa de cron novo no hPanel). A Meta tem trava própria (`GET_LOCK('crm_meta_sync')`) e prazo de 120 s por execução: o WhatsApp e as automações nunca esperam a Meta (se a Meta ainda estiver rodando, o cron seguinte processa o WhatsApp e só marca `meta_ocupado=1`). Janelas internas:
  - atribuição dos leads com anúncio: toda execução (até 10 buscas de 10 s na Meta; nenhuma quando há aviso de token);
  - estrutura: quando a última com sucesso tem 6 h ou mais;
  - insights: uma vez por dia, a partir das 6h locais (America/Sao_Paulo), de **min(último dia ok − 3, hoje − 3) até hoje, no máximo 30 dias, em lotes de 7 dias** (recupera os dias perdidos depois de uma falha longa; o que não couber no prazo segue na execução seguinte; `meta_ads_insights_dia` só é marcado quando a janela termina);
  - **releitura de ontem e hoje às 8h, 11h, 14h, 17h e 20h** (horário da loja), uma vez por horário, depois da rotina das 6h, dentro do mesmo prazo e trava;
  - carga inicial: um lote de 7 dias por execução enquanto estiver em andamento (se sobrar prazo);
  - falha: nova tentativa em 30 min; limite de uso: pausa até `meta_ads_pausado_ate` (tempo informado pela Meta, mínimo 15 min, sem repetir a chamada); erro de token/permissão: aviso em Configurações e na tela Campanhas.
  - Dias sem insights (sem cobertura em `meta_insights_dias`) entre o início da carga e hoje aparecem num aviso em Campanhas e em Configurações; os mais antigos que 30 dias só voltam pela Carga inicial.

- **Etapa 6:** o mesmo `run.php` chama `Conversoes::cron()` **depois de soltar a trava do WhatsApp e antes do `MetaSync::cron()`**, com trava própria (`GET_LOCK('crm_conversoes')`) e prazo de 60 s (a execução inteira fica abaixo de 3 min mesmo com a Meta lenta). Resumo do cron: `conversoes_enviados`, `conversoes_falhas`, `conversoes_expirados`, `conversoes_avaliadas`, `conversoes_presos` e, quando for o caso, `conversoes_ocupado`, `conversoes_pausado`, `conversoes_sem_config`.

- **Etapa 7:** o mesmo `run.php` tem a parte `paineis`: `tempos_resposta` (preenche até 500 `primeira_resposta_min` que faltam) e `cache_painel_apagado` (apaga o cache vencido, até 5.000 por vez). Sem cron novo no hPanel.

- **Etapa 8: um único cron no hPanel** (`*/5 * * * * .../app/cron/run.php`). O agendador em PHP (America/Sao_Paulo) decide: backup às 3h (no fim do `run.php`, trava própria), limpeza às 4h (parte `limpeza`), insights da Meta às 6h, estrutura a cada 6 h, resumo às 7h30. Nenhum horário convertido à mão. **Na migração (Fase 1):** registrar aqui o fuso real do cron com o teste do guia (parte 10: `date; date -u; php -r 'echo date_default_timezone_get();'`). Resultado: _a preencher na migração_.

- **Etapa 9:** o mesmo `run.php` tem a parte `posvenda` (dentro da trava principal, a cada execução, sem horário do Agendador; tudo com chave única, então repetir não duplica): cria o pedido que faltar para venda recente; garante a tarefa de confirmação dos compromissos agendados dos próximos 60 dias e cancela a dos que deixaram de estar agendados; cria as tarefas de pós-montagem dos pedidos montados nos últimos 30 dias; e avisa (sino) gestores e o vendedor do lead dos pedidos atrasados e com prazo em até 7 dias sem Pronto (`ped_atraso:`/`ped_prazo:{pedido}:{prazo}:{usuário}`, um aviso por prazo). Resumo do cron: `posvenda_pedidos`, `posvenda_confirmacoes`, `posvenda_alertas`, `posvenda_tarefas`. Sem cron novo no hPanel.

## Configurações necessárias (`app/config.php`)
- `app.url`, `app.chave` (gerada), `app.cdn`, `app.debug` (false em produção).
- `db.*`: host, porta, nome, usuario, senha.
- `whatsapp.*` (Etapa 4): `token` (token de sistema permanente), `app_secret` (assina o webhook), `graph_base` (`https://graph.facebook.com`). Vêm vazios no exemplo e no instalador; a usuária digita no `app/config.php` pelo Gerenciador de arquivos. Os IDs (phone number, WABA, app) e o verify token ficam em Configurações > WhatsApp.
- `meta_ads.*` (Etapa 5): `token` (token de usuário do sistema com `ads_read` e acesso à conta de anúncios; pode ser o mesmo usuário do sistema do WhatsApp se tiver a permissão) e `graph_base` (`https://graph.facebook.com`). Vêm vazios no exemplo e no instalador; a usuária digita no `app/config.php`. Conta, versão e action_type ficam em Configurações > Anúncios Meta. **Servidor já instalado:** acrescentar o bloco `'meta_ads' => ['token' => '', 'graph_base' => 'https://graph.facebook.com']` ao `app/config.php` (o instalador só gera em instalação nova).
- `conversoes.*` (Etapa 6): `dataset_id` (só números, do Gerenciador de Eventos), `token` (usuário do sistema com `whatsapp_business_management` e `whatsapp_business_manage_events`) e `graph_base` (`https://graph.facebook.com`). Vêm vazios no exemplo e no instalador; nunca aparecem na tela nem no log. **Servidor já instalado:** acrescentar `'conversoes' => ['dataset_id' => '', 'token' => '', 'graph_base' => 'https://graph.facebook.com']` ao `app/config.php`. O ID da WABA vem de Configurações > WhatsApp.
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

## Testes da Etapa 5 (cópia local, Marketing API simulada em 127.0.0.1:8098)
- Simulador: `/tmp/pw/e5/sim_meta.php` (formato da documentação: `data`/`paging.next` com `access_token` na URL, `error {message, type, code, error_subcode, fbtrace_id}`, cabeçalhos de uso; modos para 190, 200, 5xx, 80000 curto e longo, 100/1487534 e diferença com o total da conta). Gasto de 29/11 a 06/12/2026: Quartos R$ 150,77, Cozinhas R$ 159,22, Cama R$ 145,64 (inclui anúncio pausado, arquivado e excluído).
- `/tmp/pw/e5/t_minimos.js`: **52 de 52** (saída em `crm-etapa5/testes/t_minimos_saida.txt`): números por campanha e soma R$ 455,63 na tela e nos três níveis do banco; data como DATE; cron duas vezes e cron + botão ao mesmo tempo sem duplicar; reprocessar o mesmo período sem duplicar; lead com anúncio do banco e lead com anúncio só na Meta (GET /{ad_id}) recebendo conjunto e campanha, com auditoria e contagem na tela; token inválido com aviso em Configurações e em Campanhas; permissão (#200) com aviso próprio; aviso some com o token certo; token nunca no HTML nem no log; 5xx e limite com nova tentativa; dados demais dividindo o período; limite longo pausando o cron; conferência com o total da conta; frase curta, vazia de letras e repetida recusadas; frase salva atribuindo pela regra da Etapa 4; linha nos três níveis; leads sem origem com atribuição manual e auditoria; carga de 20 dias em 3 lotes com barra 100%; CSRF; vendedor 403 em todas as telas e ações novas e sem item no menu; paginação sem token na URL.
- `/tmp/pw/e5/u_telas.js`: Campanhas e Configurações > Anúncios Meta em 390x844, 1366x768 e 1366x625 sem rolagem lateral, sem alvos menores que 44 px, campos de 16 px, axe sem violações, console limpo. Prints em `crm-etapa5/testes/`.
- Regressão: `e4/c_caixa.js` 44/44; `e4/d_ficha.js` 13/13 (o item "tarefa mostra Abrir conversa" depende de existir tarefa de hoje para a conversa mais recente do vendedor; foi criada uma tarefa de teste para isso); `e4/smoke.js` sem erros de console, só os interruptores de 20 px já aceitos.
- Não testado aqui: Meta real (token, permissões, números reais, fuso, link do Gerenciador), LiteSpeed/Hostinger (tempo de execução do botão e da carga).
- **Correções da revisão (02) e dos testes (08), 08/12/2026** — provas em `/tmp/pw/e5f/`:
  - `t_minimos_f.js` 53/53 (cópia do `t_minimos.js` com o item de limite trocado para "não repete e pausa"; o original para nesse item de propósito, porque esperava a nova tentativa).
  - `p_telas.js` 29/29: frases "Olá!!!!!!!!!!!!", "a b c", "oi oi" recusadas no servidor e na tela, dica visível, frase curta antiga ignorada na atribuição; anúncio de Cozinhas + campanha Quartos → 422; só o anúncio → campanha e conjunto do anúncio; cron não mexe em manual nem mistura campanha/conjunto; campos excludentes; `<template>` único (30 seletores com as 12 campanhas); filtros "Arquivados" e "Sem dados da Meta" separados com selo próprio; aviso de dia sem insights e sumiço depois de reler; atribuição manual com Meta lenta em 10 s e 1 chamada; limite na atribuição manual pausa 20 min.
  - `p3_cron_lento.js` 7/7: com a Meta respondendo em 25 s, o cron A segue preso na Meta enquanto o cron B processa uma mensagem do WhatsApp em < 1 s (`meta_ocupado=1`); o cron A para em 119 s (prazo de 120 s) sem repetir a chamada que esgotou o tempo.
  - `p4_p12.sh` 16/16: janela de recuperação (25/11 → lotes 22/11..28/11, 29/11..05/12, 06/12..07/12), teto de 30 dias, aviso de dia sem insights, releitura às 8h/11h/20h, nada às 7h30/10h55/21h10.
  - `p11_concorrencia.sh`: 3 rodadas de cron ×2 + botão ×2 + insights direto ×5 + lote da carga ×5 em paralelo, com a Meta lenta (0, 1 e 2 s): banco igual à referência (29/11..06/12: campanha 24, conjunto 32, anúncio 64 linhas, R$ 455,63 em cada nível) e campanha = soma dos anúncios em todos os dias; a observação da 08 (315 linhas, gasto menor) não se reproduziu.
  - `p_cli.sh` 13/13: `paging.next` sem `/vNN.N/`, de outra origem ou com usuário recusado; limite com `reset_time_duration` 2400 s → 1 chamada e pausa de 40 min; `estimated_time_to_regain_access` 30 → pausa de 30 min sem espera; `graph_base` http externo recusado sem chamada; localhost aceito.
  - Regressão: `e5/u_telas.js` sem rolagem lateral, sem alvos pequenos, axe sem violações nas três larguras (uma execução teve 1 `ERR_ABORTED` do polling `/alertas` ao trocar de página; a seguinte saiu limpa); `e4/c_caixa.js` 44/44; `e4/d_ficha.js` 12/13 depois das 22h locais (a tarefa de teste vence em UTC+2 h e cai no dia seguinte; com vencimento em 10 min, 13/13); `e4/smoke.js` só os interruptores de 20 px já aceitos.

## Testes da Etapa 6 (cópia local, API de Conversões simulada em 127.0.0.1:8097)
- Simulador `crm-etapa6/testes/sim_capi.php` (`/tmp/pw/e6/`): formato da documentação; confere `action_source`, `messaging_channel`, `user_data` (recusa telefone/nome/e-mail), nome do evento contra a lista aceita, `event_time` acima de 7 dias (recusa o lote) e dataset; modos token (190), 5xx (código 2), limite (80004 com `estimated_time_to_regain_access` 20) e lento (40 s); grava o que recebeu sem o token.
- `/tmp/pw/e6/t_minimos.js`: **60 de 60** (saída em `crm-etapa6/testes/t_minimos_saida.txt`): lead de anúncio criado pelo webhook com `ctwa_clid` até a venda com os 4 eventos uma única vez (InitiateCheckout 15000 BRL; Purchase único de 20.500,50 = dois ambientes); voltar da venda antes do envio = desfeito e reativado ao voltar; para trás e para frente sem duplicar; OrderCanceled depois da venda enviada sem reenviar o Purchase; venda cancelada antes do envio sem Purchase nem OrderCanceled; orgânico `sem_ctwa_clid`; lead de teste não enviado e enviado com `test_event_code` no modo teste (pela tela); código inválido 422; token errado com tentativas 5/10/20/40 min e `falhou` na 5ª, aviso, Reenviar pela tela e envio único depois; nome recusado (lote dividido, erro gravado, aviso na configuração, nome trocado pela tela e envio); 5xx; limite com 1 chamada e pausa de 20 min; expirado (lead e venda de 10/9 dias) sem derrubar o lote e contado na tela; 3 crons ao mesmo tempo e mover rápido sem duplicar; mover etapa em 15 ms com a Meta presa em 40 s (cron parou no timeout de 30 s sem repetir); CSRF; vendedor 403 em tudo e sem menu; token e dataset fora do HTML e do log; payload sem telefone/nome; LGPD apaga os eventos; reserva `enviando` não vira desfeito no meio do envio e preso há 10 min volta à fila.
- `/tmp/pw/e6/u_telas.js`: Conversões (com e sem filtro) e Configurações > Conversões em 390x844, 1366x768 e 1366x625 sem rolagem lateral, sem alvos menores que 44 px (exceto os interruptores de 20 px já aceitos, com rótulo e linha de 44 px), campos de 16 px, axe sem violações, console limpo (só `ERR_ABORTED` de pedido cancelado pela troca de página). Resumo em `crm-etapa6/testes/u_telas_saida.txt`; prints `conversoes_*.png`, `config_conversoes_*.png`, `t10_nome_recusado.png`, `t12_expirado.png`.
- Regressão: `e5f/t_minimos_f.js` 53/53; `e4/c_caixa.js` 44/44; `e4/smoke.js` só os interruptores de 20 px já aceitos e console limpo; `e3r/reg.js` todos PASSOU, sem erros de console/rede.
- Não testado aqui: dataset e token reais (ver Pendências), Testar eventos da Meta, LiteSpeed/Hostinger.

## Correções da revisão (02) e dos testes (08) da Etapa 6 (08/12/2026, cópia local)
- Arquivos: `app/src/Service/Conversoes.php`, `app/src/Service/MetaGraph.php`, `app/src/Controller/ConversoesController.php`, `app/views/conversoes/index.php`, `app/views/configuracoes/aba_conversoes.php`. Sem migration nova (o status `anterior` cabe no VARCHAR(20); `conversoes_varredura_id` é criada pelo sistema).
- 1. Varredura: cursor composto (atualizado_em, id) quando o lote vem cheio; sobreposição de 10 min só com lote incompleto. Prova: 650 oportunidades com o mesmo `atualizado_em` (UPDATE em massa); código antigo parado em 460/650 com a marca sempre igual; corrigido: 2 varreduras, marca avança e 650/650 avaliadas.
- 2. Volta para pendente zera `tentativas` e `proxima_tentativa_em` (antes ficava 3 e a próxima em 1 h; agora 0 e NULL).
- 3. Evento religado: Configurações > Conversões reconfere na hora as linhas `desligado` do evento ainda no prazo, e a varredura trata `desligado` de eventos ligados. E1 da 08 (`t_borda2.js`): REPROVADO antes, APROVADO depois.
- 4. Oportunidade lida dentro da transação, depois do `FOR UPDATE`.
- 5. POST da Conversões não começa com menos que o timeout inteiro (30 s); o lote fica na fila sem gastar tentativa.
- 6. Status `anterior` para QualifiedLead (e InitiateCheckout/Purchase sem data) que já valiam antes de `conversoes_inicio`.
- 6b (reconferência 02+08): editar só o título de uma oportunidade antiga já qualificada fazia o QualifiedLead sair com a data de hoje, porque a auditoria lista todos os campos da ficha. Agora a ficha grava `"qualificou": true` só na passagem real para 1, e é isso que a regra procura. Prova: R5 e R5b APROVADO, t_fluxo 67/67, t_minimos 60/60 (`/mnt/project-files/crm-etapa6/testes/reconferencia/correcao_item6/`).
- 7. "Enviando" com cor própria e contado em "Enviando agora" nos totais.
- 8. Aviso de token com impressão digital: some no cron seguinte à troca do token/dataset (mesmo sem fila) ou na próxima chamada aceita; a tela diz isso.
- Provas (saídas em `crm-etapa6/testes/correcoes/`, scripts em `correcoes/scripts/`): `prova_varredura.php` (itens 1 e 2, antes e depois), `prova_itens.php` 16/16 (itens 5, 6 e 8), `e1_religar.js` 2/2, `e7_enviando.js` 1/1 (prints 390 e 1366), `e8_aviso.js` 2/2. Testes do desenvolvedor `e6/t_minimos.js` 60/60; prova da 08 `t_fluxo.js` 67/67, `t_borda2.js` 9/9 (com o E1), `t_telas.js` 85/85. Regressão: `e5f/t_minimos_f.js` 52/53 (a única falha, "Cron 1ª vez roda estrutura e insights", é de horário: os insights só rodam a partir das 6h locais e a execução foi às 00h19; na execução da 08 às 23h passou), `e4/c_caixa.js` 44/44, `e3r/reg.js` 24 PASSOU, sem erros de console.
- Ajustes só nos testes (cópias com outro nome; os originais não mudaram): saída redirecionada para `correcoes/`; pré-carga `fetch_retry.js` repete uma vez o `fetch` quando o Apache já fechou a conexão keep-alive (o `execSync` do cron trava o laço do Node; o mesmo erro "other side closed" acontece no código antigo b3f5f5d, saída guardada).

## Testes da Etapa 7 (cópia local, 08/12/2026)
- Seed de carga `ferramentas/seed_paineis.php`: só pela linha de comando, exige `--confirmo-copia-local` e `app.url` em localhost/127.0.0.1. Marca tudo: `contatos.observacoes = 'SEED_ETAPA7'`, `oportunidades.titulo = 'SEED_ETAPA7'`, WhatsApp +5599970..., IDs da Meta começando com 9707 (4 campanhas, 8 conjuntos, 16 anúncios, 120 dias de insights). Gera 5.000 leads com histórico, ambientes, conversas e mensagens (semente fixa 7). Contar: `sudo -u www-data php /var/www/crm/ferramentas/seed_paineis.php --confirmo-copia-local --contar`. **Apagar:** `... --confirmo-copia-local --apagar` (apaga só o que tem as marcas, em lotes, e limpa `painel_cache`). Estado atual: **apagado** (contagem 0 em `crm-etapa7/testes/seed_apagado.txt`).
- `/tmp/pw/e7/t_minimos.js`: **54 de 54** (`crm-etapa7/testes/t_minimos_saida.txt`): conferência com planilha gerada direto do banco (SEED7 Campanha 1, 01 a 30/11/2026: investimento R$ 2.782,14; por data do lead 15 vendas, R$ 652.197,00, ROAS 234,42x; por data da venda 16 vendas, R$ 729.527,00, ROAS 262,22x; igual na tela e no CSV); troca de coorte; período sem dados com "—"; tempo de resposta descontando a noite (quinta 17:55 → sexta 08:05 = 10 min; sexta 17:30 → segunda 08:20 = 50 min); cache de 5 min por perfil; vendedor sem investimento/ROAS na tela e no CSV e sem dados de outro vendedor; CSRF e 403 nos POST de metas; proteção contra fórmula e XSS; carga sem cache com 5.000 leads entre 94 e 262 ms até os gráficos (servidor entre 44 e 166 ms; meta < 2 s).
- `/tmp/pw/e7/t_telas.js`: **195 de 195** (`crm-etapa7/testes/t_telas_saida.txt`): tráfego (duas coortes), atendimento, Início e Configurações > Metas, gestor e vendedor, em 390x844, 1366x768 e 1366x625: sem rolagem lateral, alvos de 44 px, campos de 16 px, axe sem violações, console e rede limpos. Prints `<pagina>_<perfil>_<largura>.png`.
- Migration 010 aplicada numa base vazia temporária (`crm-etapa7/testes/migration_base_limpa.txt`), depois apagada.
- Regressão: `e6/t_minimos.js` 60/60 (com `fetch_retry.js`); `e5f/t_minimos_f.js` 52/53, a única falha é "Cron 1ª vez roda estrutura e insights", porque os insights só rodam a partir das 6h locais e o teste rodou à 01h07 (comportamento esperado, `MetaSync::HORA_INSIGHTS = 6`); `e4/c_caixa.js` 44/44; `e3r/reg.js` todos PASSOU, sem erros de console/rede. Saídas `crm-etapa7/testes/regressao_*.txt`.
- Não testado aqui: dados reais da Meta, LiteSpeed/Hostinger, versão do MySQL da Hostinger.

### Correções da Etapa 7 (squad 09, 08/12/2026, cópia local)
- Itens aplicados: 1 (funil e conversão pela coorte do lead; conversas → leads "—" com "fontes diferentes"), 2 (filtro de funil/origem tira custos e ROAS, com aviso; investimento como total sem o filtro), 3 (chave do cache com `podeVerFinanceiro()`), 4 (valores de 7 e 8 dígitos sem quebra), 5 (ROAS "2,35x" na tela; CSV com número puro e vírgula decimal, como já estava), 6 (plural), 7 ("Horário de Brasília"), 8 (Listas, Funis/Etapas, Horário, Campanhas e Usuários limpam o cache). Item 9: o corte do título em 390 px vem de antes (Melhoria, não mexido).
- Provas em `crm-etapa7/testes/correcoes/` (scripts em `/tmp/pw/e7c/`):
  - `antes_prova_itens.txt` (código 4193700: 31 de 37 reprovados) e `depois_prova_itens.txt` (**37 de 37**): funil 01/11/2026 por data da venda tinha Orçamentos 155,6% (orçamentos de outra coorte), agora igual ao da coorte do lead; 13/10/2026 (37 leads de anúncio × 32 conversas) passava 115,6%, agora "—" (fontes diferentes) na tela e no CSV; atendimento 10,8% → 8,8% (mesmo nas duas leituras); filtros `funil=1` e `origem=38` com custos/ROAS "—" em cartões, campanha/conjunto/anúncio/total, linhas e CSV; ROAS com "x"; "1 vendas de 8 leads" → "1 venda de 11 leads"; "Horário de America/Sao_Paulo" → "Horário de Brasília"; salvar margem da Cozinha: cache 12 → 0 e ROAS sobre margem "—" → "44,84x" na hora (antes ficava "—" por até 5 min); margem devolvida ao valor original (vazia).
  - `prova_php_saida.txt` (14 de 14): chave do cache = SHA-256(painel|v2|escopo|fin:1/0|filtros), gestor ≠ vendedor; plural; ROAS; nome dos 8 fusos.
  - `item4_cartoes_saida.txt` (13 de 13) e prints `item4_*`: "R$ 4.546.037,00" e "R$ 45.531.428,03" no tráfego e "R$ 29.250.645,03" no Início (venda temporária marcada SEED_ETAPA7, apagada no fim) em 1 linha, sem vazar do cartão, em 390x844, 1366x768 e 1366x625. Antes: 2 linhas (`antes_sonda.json`).
  - `item9_cabecalho.txt`: o título cortado em 390 px acontece também em Kanban, Leads e Tarefas e o cabeçalho não mudou na Etapa 7.
- Testes do desenvolvedor (cópias `t_minimos_c.js` e `t_telas_c.js`; os originais não mudaram): `t_minimos` **54 de 54** (ajuste legítimo: o ROAS esperado da tabela ganhou o "x"); `t_telas` **279 de 279** (acrescentadas as páginas tráfego com filtro de funil + leitura por data da venda e atendimento por data da venda): axe 0, sem rolagem lateral, alvos 44 px, campos 16 px, console e rede limpos, vendedor sem investimento/custo/ROAS no HTML. Saídas `correcoes/t_minimos_saida.txt` e `correcoes/telas_t_telas_saida.txt`.
- Prova da 08 (cópias em `/tmp/pw/e7c/q/`, saídas `correcoes/e7q_*.out`; rodadas também no código 4193700, `correcoes/e7q_HEAD_*.out`): perfis 19/19, interação 7/7 (2ª execução), ROAS×meta 2/2, faixas 2/2, metas 2/2, atendimento 21/22, conferência 8/21 e filtros 6/11. As reprovações de conferência, filtros e a de faixas do atendimento acontecem **igual no código antigo**: os dados E7Q L11, L12 e L13 foram criados pelos próprios scripts da 08 (t_cache, t_cache2, t_perfis) depois da planilha. Única mudança de resultado por causa das correções: t_filtros procurava o texto antigo "não muda com os filtros de funil e origem" (o aviso agora diz "o investimento mostrado é o total sem esse filtro"). As falhas de "console e rede" que aparecem e somem entre execuções são `net::ERR_ABORTED` de navegação cortada pelo próprio script.
- Regressão: `e6/t_minimos.js` 60/60 (com `fetch_retry.js`), `e4/c_caixa.js` 44/44, `e3r/reg.js` 24 PASSOU, sem erros de console. Saídas `correcoes/regressao_*`.
- Seed carregado para as provas e **apagado** no fim (`correcoes/seed_apagado.txt`: contagem 0). Dados E7Q da 08 mantidos.

- Decisões finais do squad 09 sobre as correções da Etapa 7: (a) aceita a extensão do item 2 (com filtro de funil ou origem, a taxa conversas → leads também mostra "—"); (b) no funil de tráfego, passagem acima de 100% entre etapas da mesma coorte (lead que pulou etapa, ex.: venda presencial sem orçamento) mostra "—" com a nota "nem todo lead passa por todas as etapas" (`PainelTrafego::funil`). O funil do atendimento usa alcance acumulado por etapa e nunca passa de 100%. (c) Campanhas e Conversões passam a mostrar o fuso com `ConfiguracoesController::rotuloFuso` ("Horário de Brasília").

## Testes da Etapa 8 (cópia local, 08/12/2026)
- Construtor (10+07), evidências em `crm-etapa8/testes/item3/`: backup 2x no mesmo dia e 2 ao mesmo tempo; rotação com arquivos simulados; restauração em banco separado com contagem e CHECKSUM TABLE (37 de 38 iguais; `configuracoes` difere só nas 3 chaves `backup_*` gravadas depois do retrato); casos-limite (emoji, aspas, \0, BLOB 00/FF, BIT, DECIMAL, DOUBLE, coluna gerada); pico de 10 MB com tabela de 150 MB e memory_limit 64 MB; limpeza com linhas antigas marcadas; prints da Saúde.
- Revisão de segurança (02), evidências em `crm-etapa8/seguranca/`: nenhum Crítico; 2 Importantes corrigidos (tarefas e cidades); vendedor sem acesso por URL, id trocado e JSON (40 oportunidades, 40 conversas, 39 mídias, 5 PDFs, 30 tarefas, 30 contatos alheios: 404); sem investimento/custo/ROAS no HTML, JSON e CSV; XSS em 11 campos sem execução; webhook 403 sem assinatura e 413 acima de 3 MB; CSRF 403; sessão regenerada no login; bloqueio na 5ª senha errada.
- Teste independente (08), evidências em `crm-etapa8/testes/teste08/`: **APROVADO com ressalvas** (só Melhorias). 126 telas (gestor e vendedor, 390x844, 1366x768, 1366x625) com 200/403 corretos, console sem erro, nenhum 404, sem rolagem lateral; axe-core 4.14.1 em 56 telas com 0 violações; restauração real com 37 de 37 tabelas na contagem, estrutura e AUTO_INCREMENT.
- Agendador (pedido da usuária, `crm-etapa8/testes/portao/agendador.txt`): teste de horários com o processo em UTC, Asia/Tokyo e America/Los_Angeles, 10 de 10 em cada (02:59 não roda; 03:00 roda; repetição em menos de 1 h não roda; nova tentativa depois de 1 h; mesmo dia não repete; 00:30 do dia seguinte não roda; 03:00 do dia seguinte roda; dia local em 23:30). `run.php` duas vezes com o servidor em Asia/Tokyo: a 1ª fez backup e limpeza (apagou a linha de teste E8A de 40 dias), a 2ª não repetiu. Resumo por e-mail (modo log): 1 na 1ª execução, 0 na 2ª. Aba Saúde com o quadro da agenda em 390 e 1366 px, sem erro de console e sem rolagem lateral.
- Correções do squad 09 depois da 08 (`crm-etapa8/testes/portao/`): `restaurar.php --conferir` agora recusa `INSERT ...; DROP TABLE ...` na mesma linha e texto puro com extensão `.sql.gz` (antes passavam); "Follow-ups atrasados" do vendedor: 0 com a tarefa atrasada em lead de outro vendedor e 1 quando o lead é dele (antes contava 1 nos dois); texto da Saúde "Quando o sistema avisa..."; contagem de arquivos da pasta de backups sem o `.htaccess`.
- Não testado aqui: Hostinger/LiteSpeed (o `.htaccess` só foi testado no Apache), PHP do cron da Hostinger, `max_allowed_packet` do servidor, dados reais da Meta.

## Testes da Etapa 9 (cópia local, 08/12/2026)
- Construtor (10+07), evidências em `crm-etapa9/testes/construcao/` (prints em `prints/`, scripts em `scripts/`, senhas tiradas):
  - Venda gerando pedido (`t1_venda_pedido.txt`): 3 vendas pela API do Kanban criaram 3 pedidos em Contrato com auditoria `pedido_criado`; desfazer a venda marcou `cancelado_em`, refazer reativou o mesmo pedido (1 pedido só); vendedor de outro lead recebe 404.
  - Conflito de agenda (`t2_conflito.txt`, `ui_fluxos_cliques.txt` F1): 409 com a lista do conflito; `confirmar=1` grava; horários encostados não conflitam; outro responsável não conflita; tarefas de confirmação às 9h do dia anterior; remarcar troca a tarefa; cancelar cancela; Realizado/Não compareceu recusado antes do início (também pela edição); taxa de não comparecimento no painel de atendimento (50,0%, 1 de 2).
  - Atraso alertando (`t3_atraso.txt`): prazo ontem → "está atrasado" e prazo em 3 dias → "ainda não está Pronto", para gestor e vendedor do lead; segunda execução do cron não repete.
  - Assistência (`t4_assistencia.txt`, F7): aberta → agendada pela agenda (tipo travado em Assistência) → resolvida (exige o que foi feito); outro vendedor 404.
  - Pós-montagem (`t5_posmontagem.txt`, F4/F5): Montado cria 3 tarefas para o vendedor e a recompra em +180 dias da montagem (08/12/2026 → 06/06/2027); concluir "Pedir avaliação" marca o pedido; NPS 11 recusado; registrar NPS conclui a tarefa; voltar para Entregue cancela as pendentes e a recompra, montar de novo reabre a recompra; Kanban de pedidos por "Mover" e arrastando.
  - Troca de vendedor (`t6_troca_vendedor.txt`, F6): 3 tarefas pendentes e 1 compromisso do vendedor anterior passaram; tarefa concluída, anotação, conversa e mensagens visíveis ao novo; vendedor anterior com 404 na ficha, conversa, tarefa, compromisso, anotação e pedido, e sem o lead nas listas; "Follow-ups atrasados" passa do anterior para o novo; avisos do sino do anterior sobre o lead apagados; `historico_responsavel` e auditoria `vendedor_trocado`; vendedor não troca (403); nome com `<img>` aparece como texto.
  - Painel de pós-venda (`t7_painel.txt`): números conferidos à mão para gestor, vendedor 4 e vendedor 5.
  - `run.php` duas vezes (`cron_idempotencia.txt`): a segunda execução não muda nenhuma contagem.
  - Telas novas (`ui_matriz_telas.txt`): agenda semana/mês, pedidos, pedido, painel, Configurações > Pós-venda, aba da ficha e Kanban, gestor e vendedor, 390x844, 1366x768 e 1366x625: console limpo, sem rolagem lateral, alvos ≥ 44 px, campos com 16 px; menu inteiro alcançável em 625 px. Cliques reais (`ui_fluxos_cliques.txt`): F1 a F8 todos OK.
  - Regressão (`ui_regressao_telas.txt`): 22 telas do gestor e 11 do vendedor em 390 e 1366: HTTP 200, console limpo, sem rolagem lateral, Bootstrap carregado (integrity aceito pelo navegador).
- Não testado aqui: Hostinger/LiteSpeed, arquivo do jsDelivr byte a byte (bloqueado), envio real de nada (nenhum template é enviado pela agenda).

- Revisão (02), `crm-etapa9/revisao02/RELATORIO_REVISAO.md`: nenhum Crítico; 2 Importantes corrigidos (tarefa de confirmação que sumia ao remarcar e voltar ou cancelar e reagendar; nome do montador na auditoria).
- Teste independente (08), `crm-etapa9/testes/teste08/`: **APROVADO com ressalvas**. Testes mínimos, troca de vendedor, perfis/IDOR, SRI (inclusive teste negativo com 1 byte trocado), painel contra o banco (9 números), cron 2x e migration 011 em base vazia aprovados. Achou 2 Importantes de acessibilidade na agenda e 5 Melhorias.
- Correções do squad 09 no portão (`crm-etapa9/testes/portao_saida.txt`): contraste da agenda (sem opacidade; dias fora do mês #565e64) e nome acessível do dia do mês com o número visível: axe 0 violações na agenda semana e mês e no painel de pós-venda, em 1366 e 390 px, sem rolagem lateral; resolver a assistência cancela a visita futura e a tarefa de confirmação (compromisso 40 → cancelado, tarefa cancelada); painel de pós-venda sem pedidos cancelados no tempo de resolução, NPS e avaliações (cache `v4`); "antes era 0" sem repetição. Console sem erros.
- Ajustes pedidos pela usuária depois do portão (construtor 10+07), evidências em `crm-etapa9/testes/ajustes/`:
  - Troca de vendedor (`t1_troca.txt`): 3 tarefas pendentes do vendedor anterior passaram; a do gestor, a de outro usuário (usuário de teste E9A) e a sem responsável ficaram; concluída ficou com o anterior; compromisso futuro do anterior passou, o passado e o do gestor ficaram; `historico_responsavel`, auditoria e linha do tempo com 3 tarefas e 1 compromisso; vendedor não troca (403).
  - Venda desfeita (`t2_servidor.txt`, `ui_cliques.txt`, `t3_banco_depois_ui_rodada1.txt`, `t3b_banco_depois_ui_rodada2.txt`): sem `confirmado` o servidor responde 409 e nada muda (inclusive para Venda cancelada); outro vendedor 404. Cliques reais em 1366 e 390 px, duas rodadas: Contrato pelo Kanban sem aviso; Em produção pelo Kanban com aviso (Voltar não muda nada; confirmar cancela); Pronto pela ficha, para Venda cancelada, com o modal do motivo e depois o aviso (Esc não muda nada; confirmar cancela). Em cada venda: pedido cancelado, 4 compromissos futuros cancelados (entrega do pedido, montagem e medição da oportunidade, assistência), visita futura, entrega passada e compromisso de outra oportunidade intactos; 4 confirmações canceladas; 1 tarefa de aviso com a lista e o montador. Reativar pela ficha reativa o pedido e não volta os compromissos; desfazer de novo pelo Kanban (390) criou a 2ª tarefa. Botões do aviso com 44 px, texto com 16 px, foco inicial em "Voltar sem desfazer", `aria-modal`; axe 0 violações com o aviso aberto e nas telas afetadas (Kanban, ficha, pedido, pedidos, agenda, tarefas) em 390 e 1366; sem rolagem lateral; único registro no console é o 409 esperado do aviso (mesmo caso do conflito de agenda).
  - `run.php` duas vezes (`t4_cron_2x.txt`): nenhuma tarefa de aviso, compromisso ou auditoria a mais. Permissões (`t5_permissoes.txt`): outro vendedor recebe 404 no pedido, na ficha, ao concluir a tarefa de aviso, ao mudar o compromisso e ao mover; não vê a tarefa na lista. Agenda (`t6_regressao_agenda.txt`): reagendar o compromisso cancelado limpa o motivo e volta a assistência para Agendada; cancelar à mão deixa o motivo vazio. Migration 012 (`t0_migration.txt`).
  - Correção junto: a página da ficha (`/oportunidades/{id}`) tinha "heading-order" no axe (h3 sem h2); ganhou um h2 só para leitor de tela.
- Ajustes da usuária (troca só das tarefas do vendedor anterior; venda desfeita cancela os compromissos futuros, cria a tarefa de aviso e pede confirmação com pedido em produção ou pronto): construção em `crm-etapa9/testes/ajustes/`, revisão 02 em `crm-etapa9/revisao02/RELATORIO_REVISAO_AJUSTES.md` (2 Importantes corrigidos: Funis e cron), teste 08 em `crm-etapa9/testes/teste08_ajustes/` (**APROVADO**: 9 combinações canal × status × destino sem falhas, servidor exige a confirmação, cron 2x sem efeito a mais, axe 0, sem erro de CSP). No portão, a tarefa de aviso passou a vencer às 23h59 do dia do cancelamento (horário da loja).
- Lista de ressalvas da Etapa 9: `docs/RESSALVAS_PORTAO_ETAPA9.md`.

## Pendências
- **Etapa 9: lista completa das ressalvas do portão (gravidade, bloqueio e dono): `docs/RESSALVAS_PORTAO_ETAPA9.md`.**
- **Etapa 9 (para o squad aprovar):**
  - Decisões tomadas pelo construtor (a aprovar): a tarefa de confirmação vai para o vendedor do lead (não existe perfil "atendente"), às 9h do dia anterior, sem envio de template; compromisso só pode ser marcado Realizado/Não compareceu depois do início; o conflito é aviso (pode agendar mesmo assim); pedido automático só para vendas a partir da migration (as antigas têm o botão "Criar pedido"); venda desfeita cancela o pedido em vez de apagar (e, por decisão da usuária, cancela os compromissos futuros ligados e cria a tarefa de aviso); número do pedido digitado à mão; tipo de assistência "Outro" além dos 3 do documento; tarefas de pós-montagem no dia seguinte à montagem, às 9h; Entregue/Montado sem data usam hoje; na troca de vendedor passam só as tarefas pendentes e os compromissos futuros do vendedor anterior (decisão da usuária); o vendedor passa a ver todas as tarefas dos leads dele (inclusive as atribuídas a outra pessoa); painel de pós-venda sem CSV.
  - Ajustes da usuária de 08/12/2026 (troca de vendedor e venda desfeita): itens 3 e 5 das ressalvas resolvidos; pontos novos para ela decidir nos itens 16 a 18 de `docs/RESSALVAS_PORTAO_ETAPA9.md` (o principal: tarefa de outro vendedor que fica com ele na troca não aparece para ele, pela regra de escopo).
  - Na Hostinger: rodar as migrations 011 (conferir antes que `pedidos` não tem duplicadas) e 012; conferir no navegador que nenhum arquivo do jsDelivr é recusado por integrity.
  - O 409 do aviso de conflito aparece no console do navegador como "Failed to load resource" (é a resposta esperada do conflito; o mesmo já acontece com o 409 de WhatsApp duplicado da Etapa 2). O 409 do aviso de venda desfeita (pedido Em produção ou Pronto) aparece do mesmo jeito.
  - Dados de teste E9 na cópia local (só `crm_teste`), lista no relatório de entrega da Etapa 9. Apagar só com ok da usuária.
- **Etapa 8: lista completa das ressalvas do portão, com gravidade, se bloqueia a publicação e quem corrige: `docs/RESSALVAS_PORTAO_ETAPA8.md`.** Resumo:
  - Espaço: o pacote de mídia é completo todo dia e fica 14 dias (até 14 vezes a pasta de mídia). Conferir a cota de disco no hPanel; se faltar, a usuária decide menos dias para os arquivos ou mais espaço.
  - Os backups do CRM ficam no mesmo servidor e provavelmente fora do backup da Hostinger (exportações dentro das pastas do site): manter os backups automáticos da Hostinger e baixar uma cópia de vez em quando.
  - Conferir na Hostinger: caso da pasta do subdomínio (guia, parte 1), `display_errors` desligado, `install.php` apagado, `email.modo = smtp`, SSL e `.htaccess` lido pelo LiteSpeed, extensões zip/zlib, caminho do PHP 8.3 do cron, limite de tempo do cron, `max_allowed_packet` (webhook de até 3 MB numa linha).
  - (Resolvido na Etapa 9) Troca de vendedor pela ficha, com a decisão da usuária: as tarefas pendentes passam para o novo vendedor.
  - Melhorias anotadas, não feitas: validade dos tokens (exige chamada nova à Meta com fonte oficial); Conversões não grava o horário da última execução do cron; `backup.php` sai com 0 quando outro backup está rodando; CSP libera o host inteiro do jsDelivr; log não mascara telefone com espaço/hífen; GET errado no webhook grava log sem limite; contagem de oportunidades em Contatos inclui as de outros vendedores; 409 de duplicidade devolve o ID de registro de outro vendedor; "Acesso bloqueado" revela que o e-mail existe; instalador mostra o texto da exceção; texto vazio do painel do vendedor cita "investimento"; lixo depois do fim do gzip passa no `--conferir`.
  - Dados de teste na cópia local (só `crm_teste`): E8S da revisão 02 (usuário 5 e registros listados em `docs/RELATORIO_SEGURANCA.md`) e auditoria dos logins de teste. Apagar só com ok da usuária.
- **Etapa 7: decisões da usuária (campos vazios até ela preencher):**
  - Margem % de cada linha (Configurações > Listas); sem margem, "ROAS sobre margem" mostra "—".
  - Meta de ROAS (Configurações > Metas e painéis); sem meta, as campanhas não ganham destaque verde/vermelho.
  - Metas do mês (quantidade e valor de vendas); sem meta, o Início mostra só o realizado.
  - Preço por mensagem do WhatsApp; sem preço, o cartão mostra só a quantidade de mensagens cobradas.
- **Etapa 7: para a publicação (skill 11):** rodar a migration 010; conferir o SRI do Chart.js 4.6.3 byte a byte contra o arquivo do jsDelivr (o proxy da cópia local bloqueou o download); confirmar MySQL 8+ ou MariaDB 10.2+ na Hostinger (funções de janela `LEAD()`); **não publicar `ferramentas/`**.
- **Etapa 7: limites conhecidos:**
  - O deslocamento do fuso é calculado uma vez por período (um período que atravesse mudança de horário de verão teria 1 h de diferença nas bordas; o Brasil não tem horário de verão hoje).
  - O Início fica em cache de 5 min (vendas novas aparecem em até 5 min).
  - Meta individual do vendedor existe no banco, sem tela de cadastro.
  - O filtro de linha usa a linha principal do lead (o rateio por ambiente aparece só na tabela por linha).
  - Investimento não filtra por funil nem por origem (a Meta não sabe disso); filtra por campanha e por linha. Com filtro de funil ou origem, custos e ROAS ficam "—" (correção do squad 09).
  - Funil e tabela por campanha sem comparação com o período anterior (decisão do squad 09: fica como limite; os cartões têm comparação).
  - Mesmo na coorte do lead, uma passagem pode passar de 100% quando o lead pula etapa: venda sem orçamento enviado (ex.: venda presencial) ou orçamento de lead sem "qualificado" marcado à mão na ficha. No fluxo normal, mover para a etapa de orçamento já marca qualificado (`OportunidadeService::etapaQualifica`). O seed de carga cria 220 orçamentos sem qualificado (perdidos com qualificado aleatório), por isso alguns dias isolados do seed mostram Qualificados → Orçamentos acima de 100%. A tela mostra o número como está (decisão pendente com o squad 09: "—" também nesses casos ou não).
  - O diário segue em dois gráficos (investimento em barras; qualificados e vendas em linhas), desvio justificado: valores em reais e quantidades não dividem o mesmo eixo.
  - Qualificados sempre pela data do lead, nas duas coortes.
  - "% no prazo" é sobre os leads respondidos; os sem resposta aparecem em cartão próprio.
  - Cartões de situação atual (sem resposta agora, follow-ups atrasados) não têm comparação com o período anterior.
  - Os tempos de 1ª resposta antigos vêm da migration 004 (aproximação pela 1ª anotação/mudança de etapa).
- **Etapa 6: depende do dataset e do token reais (a usuária cria/acha o dataset do WhatsApp no Gerenciador de Eventos e gera o token do usuário do sistema com `whatsapp_business_management` e `whatsapp_business_manage_events`; o app precisa do Marketing API Access Tier "Full Access"):**
  - Preencher `conversoes.dataset_id` e `conversoes.token` no `app/config.php`; conferir em Configurações > Conversões "preenchido" e o ID da WABA.
  - Preencher o código do Testar eventos na tela Conversões, mover um lead real de anúncio (ou de teste) e conferir no Gerenciador de Eventos: evento recebido, `action_source` business_messaging, `messaging_channel` whatsapp. Apagar o código depois.
  - Confirmar que o token no corpo JSON + cabeçalho Bearer é aceito (se não, a alternativa documentada é campo de formulário) e que a falta de `partner_agent` é aceita.
  - Conferir o formato real da resposta e dos erros (o CRM grava o texto como veio, sem o token).
  - Confirmar a janela de atribuição do `ctwa_clid` (não publicada); a recomendação da tela usa 7 dias.
- **Etapa 6: decisões tomadas (a usuária pode querer mudar):**
  - OrderCanceled é enviado (está na lista aceita), só quando o Purchase já tinha sido enviado; venda cancelada antes do envio não envia nada.
  - Todos os eventos de oportunidades sem `ctwa_clid` ficam registrados como `sem_ctwa_clid` (para os totais). O caminho alternativo da Meta com telefone em hash + `page_id` não foi implementado (dado pessoal, atribuição só de 7 dias e "não garantida").
  - Momento da venda = fim do dia da venda (fuso da loja) ou o registro, o que vier antes; venda registrada mais de 7 dias depois da data expira.
  - Modo teste manda o código em todos os eventos (inclusive os reais).
  - Lote de 200 eventos, até 1.000 por execução, prazo de 60 s por cron (`Conversoes::LOTE`, `POR_EXECUCAO`, `PRAZO_CRON`).
- **Etapa 6: para a publicação (skill 11):** rodar a migration 009; acrescentar o bloco `conversoes` ao `app/config.php` do servidor; conferir que o `graph_base` é `https://graph.facebook.com`; conferir o cron de 5 min (a tela Conversões mostra a última execução).
- **Etapa 6: limites que ficaram (correções):** oportunidade qualificada com o evento desligado não ganha linha (decisão da 08, B7); se ela não mudar depois de religar, não sai, e se mudar sai com o momento de agora. O modo teste reconfere no máximo 500 leads de teste por vez (`salvarTeste`, comportamento do documento mantido). Um aviso de permissão corrigido na Meta sem trocar o token só some na próxima chamada aceita (Reenviar).
- **Etapa 6: limites conhecidos:** a Meta não deduplica Business Messaging, então uma resposta perdida (tempo esgotado ou queda no meio do envio) seguida de nova tentativa pode duplicar um evento; a exclusão LGPD apaga a fila no CRM, não os eventos já recebidos pela Meta.
- **Etapa 5: depende do token real (usuária gera o token do usuário do sistema com `ads_read` e digita em `meta_ads.token`):**
  - Testar token em Configurações > Anúncios Meta: conferir nome da conta, status ativo, moeda BRL e fuso America/Sao_Paulo.
  - Confirmar que `ads_read` lê `/campaigns`, `/adsets` e `/ads` (a documentação diz que ads_read cobre "reporting"). Se vier erro de permissão, dar ao usuário do sistema acesso à conta de anúncios (tarefa "Analisar") ou `ads_management`.
  - Conferir os números reais de 29/11 a 06/12/2026 com o Gerenciador de Anúncios (Quartos R$ 150,77, Cozinhas R$ 159,22, Cama R$ 145,64) e a "Conferência do último lote" (soma dos anúncios x total da conta).
  - Confirmar que o filtro `ad.effective_status` com a lista completa é aceito pela v27.0 e que os campos `campaign_id`/`created_time` do conjunto vêm na leitura.
  - Conferir o link "Abrir no Gerenciador de Anúncios" (formato da barra de endereço, não documentado).
  - Rodar a carga inicial de 90 dias e medir o tempo por lote na Hostinger.
- **Etapa 5: decisões tomadas (a usuária pode querer mudar):**
  - Insights automáticos às 6h (janela de recuperação) e **releitura de ontem e hoje a cada 3 h entre 08:00 e 20:00 (8h, 11h, 14h, 17h e 20h, horário da loja)** — decisão aplicada em 08/12/2026, a usuária pode mudar (`MetaSync::HORAS_RELEITURA`). Fora disso, o número de hoje só muda com "Sincronizar agora".
  - Janela diária: últimos 3 dias completos e hoje; depois de falha, a partir de 3 dias antes do último dia lido, com teto de 30 dias (`MetaSync::JANELA_MAX_DIAS`); mais antigo, só pela Carga inicial.
  - Prazos por execução: cron 120 s, botão 240 s, lote da carga 150 s (`MetaSync::PRAZO_*`).
  - "Leads no CRM" exclui leads de teste (`is_teste`) e conta pela data de criação da oportunidade.
  - "Leads sem origem" = oportunidades do período sem campanha (inclui as que só têm um ID de anúncio que a Meta não reconheceu).
  - Frase inicial só na campanha (a regra da Etapa 4 lê só a da campanha); linha nos três níveis (anúncio > conjunto > campanha).
- **Etapa 5: para a publicação (skill 11):** rodar as migrations 007 e 008; acrescentar o bloco `meta_ads` ao `app/config.php` do servidor; conferir que o cron de 5 min está ativo (Configurações > Anúncios Meta mostra a última execução); conferir `max_execution_time` e o tempo máximo de requisição do LiteSpeed (o botão usa prazo de 240 s com `set_time_limit(300)`, a carga 150 s por lote com `set_time_limit(180)`; se o LiteSpeed cortar antes, baixar `PRAZO_BOTAO`); conferir que o `graph_base` do servidor é `https://graph.facebook.com`.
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
  - (Etapa 7, correções) Em 390 px o título no cabeçalho fica cortado ("Pa…", "Iní…", "Ka…") em todas as páginas: vem das etapas anteriores (cabeçalho sem mudança na Etapa 7; mesma Melhoria já aceita na Etapa 4). Não mexido.
  - (Etapa 7, correções) Campanhas ("Datas no fuso da conta de anúncios (America/Sao_Paulo)") e Conversões ("fuso America/Sao_Paulo") ainda mostram o identificador técnico; dá para trocar por `ConfiguracoesController::rotuloFuso` quando essas telas forem mexidas.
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
  - (Feito na Etapa 6) `Eventos::aoMudarEtapa` enfileira as conversões; `recalcularVenda` atualiza o Purchase pendente; a LGPD apaga `eventos_conversao`.
  - O polling não percebe troca de nome do contato nem exclusão LGPD até recarregar a página.
  - "Outro" nos motivos e a sugestão de funil (Cama → Série) dependem do texto da lista; se o gestor renomear, a regra muda. Avaliar um marcador na tabela `listas` numa migration futura.
  - Mesclar mantém cada oportunidade com a própria origem de anúncio (não existe origem no contato) e pode deixar o contato com duas oportunidades abertas.
  - Busca por nome/telefone vai na URL e aparece no log de acesso do servidor (padrão de busca por GET).
- **Publicação (skill 11):** conferir no hPanel `upload_max_filesize` e `post_max_size` de pelo menos 12M (PDF das propostas até 10 MB); hoje a mensagem mostra o limite real.

### Regressão final da Etapa 4 (08/12/2026, cópia local)
- Regressão independente (skill 08): 10 de 10 itens aprovados (ex-vendedor sem acesso, lote com item ruim, encerrar mantém alerta, BSUID simultâneo, mídia, custo, regras A/B/G, testes mínimos, telas em 390x844/1366x768/1366x625 com axe sem violações, smoke das etapas 1 a 3). Prints `crm-etapa4/testes/r_*.png`.
- Ajustes depois da regressão: mídia com endereço fora da Meta vira falha definitiva na 1ª tentativa; conversa que deixou de ser da pessoa sai da lista ao ser clicada ou quando o polling avisa.
- Melhoria aceita: em 390 px o título da página no topo fica cortado (o menu mostra a página ativa).

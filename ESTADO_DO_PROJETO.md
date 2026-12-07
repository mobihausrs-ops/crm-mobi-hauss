# ESTADO DO PROJETO — CRM Mobi Hauss

Atualizado ao fim da **Etapa 3 (Tarefas, follow-ups e alertas)**, em 07/12/2026. Este arquivo é o único contexto que a próxima etapa recebe.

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
  - **Primeira resposta (até a Etapa 4):** anotação registrada na ficha ou mudança de etapa. A observação digitada ao criar o lead não conta.
  - Resumo diário por e-mail aos gestores às 7h30 (configurável), entre o horário e 2 h depois; se o envio falhar, o próximo cron tenta de novo.

## Rotas
- **Públicas:** GET/POST `/login`, GET/POST `/esqueci-senha`, GET/POST `/redefinir-senha?token=`.
- **Com login:**
  - POST `/sair`
  - GET `/`: Início, com cartões zerados
  - GET/POST `/conta/senha`
  - **"Em breve":** `/conversas`, `/painel/trafego`, `/painel/atendimento`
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
- **Só gestor:**
  - GET `/configuracoes?aba=funis|listas|horario|empresa|automacoes`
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

## Crons
- `app/cron/migrate.php`: aplica migrations pendentes. Uso pela linha de comando: `php .../app/cron/migrate.php`. Não precisa ficar agendado.
- `app/cron/run.php` (Etapa 3): **agendar no hPanel a cada 5 minutos**: `*/5 * * * * /usr/bin/php /home/USUARIO/domains/DOMINIO/app/cron/run.php` (conferir o caminho do PHP 8.3 no hPanel). Só roda pela linha de comando (403 pela web), tem trava contra duas execuções ao mesmo tempo e grava `cron_ultima_execucao`, mostrada em Configurações > Automações.

## Configurações necessárias (`app/config.php`)
- `app.url`, `app.chave` (gerada), `app.cdn`, `app.debug` (false em produção).
- `db.*`: host, porta, nome, usuario, senha.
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

## Pendências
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
  - Etapa 4: trocar o critério de "sem atendimento" para "última mensagem do cliente sem resposta" (`conversas.ultima_msg_de`, `ultima_msg_em`), com uma chave de alerta por mensagem; isso cobre "mensagem nova de cliente já existente". Preencher `primeira_resposta_em` na primeira resposta pelo WhatsApp.
  - Oportunidade reaberta depois de perdida não recria os follow-ups do orçamento já cancelados (a atendente cria à mão).
  - Religar a regra de orçamento cria as tarefas dos orçamentos enviados nos 2 dias anteriores.
  - O indicador de tarefas do cartão do Kanban se atualiza ao recarregar ou quando a oportunidade muda (não a cada tarefa concluída em outra aba).
  - O e-mail diário conta como atrasadas as tarefas de antes de hoje; a tela conta até agora.
- **Para as próximas etapas (vindo da Etapa 2):**
  - Etapa 4: o webhook deve criar contato e oportunidade por `OportunidadeService::criar` (já tem a trava por número); preencher `primeira_mensagem_em`/`primeira_resposta_em`; a exclusão LGPD deve apagar também os arquivos de mídia das mensagens e o `webhook_log` do número.
  - Etapa 6: usar `Eventos::aoMudarEtapa` (chamado fora da transação); prever evento quando o valor da venda muda por ambientes (`recalcularVenda`); a LGPD deve tratar `eventos_conversao.payload_json`.
  - O polling não percebe troca de nome do contato nem exclusão LGPD até recarregar a página.
  - "Outro" nos motivos e a sugestão de funil (Cama → Série) dependem do texto da lista; se o gestor renomear, a regra muda. Avaliar um marcador na tabela `listas` numa migration futura.
  - Mesclar mantém cada oportunidade com a própria origem de anúncio (não existe origem no contato) e pode deixar o contato com duas oportunidades abertas.
  - Busca por nome/telefone vai na URL e aparece no log de acesso do servidor (padrão de busca por GET).
- **Publicação (skill 11):** conferir no hPanel `upload_max_filesize` e `post_max_size` de pelo menos 12M (PDF das propostas até 10 MB); hoje a mensagem mostra o limite real.

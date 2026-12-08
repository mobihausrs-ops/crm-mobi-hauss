# Relatório de segurança — CRM Mobi Hauss (Etapa 8, item 2)

Revisão feita em 08/12/2026 na branch `etapa8-codigo-docs`, sobre todo o `app/` e o `public_html/`, incluindo o código novo da Etapa 8 (`app/cron/backup.php`, `app/cron/restaurar.php`, `Backup.php`, `Manutencao.php`, `SaudeSistema.php`, `aba_saude.php` e a mudança no `app.js`).

Onde foi testado: na cópia local (https://localhost, servida de /var/www/crm, banco `crm_teste`, Apache com `.htaccess` ligado). Nada foi testado no site real. Nenhuma chamada foi feita a servidores externos e nenhum token foi exibido ou copiado.

Evidências citadas como `evidencias/...`: ficam na pasta do projeto `crm-etapa8/seguranca/evidencias/` (resultados dos testes, prints, diff das correções e os scripts usados), não no repositório.

Resumo em poucas linhas:
- Nenhum problema Crítico encontrado.
- 2 problemas Importantes de controle de acesso do vendedor foram corrigidos (tarefa antiga mostrava o lead de outro vendedor; filtro de cidades mostrava cidades de leads de outros).
- O instalador passou a conferir a extensão zlib, usada pelo backup.
- Melhorias e riscos que dependem da Hostinger estão listados no fim, sem mudança de código.

## 1. O que foi verificado (item por item)

### SQL injection
- Todas as consultas usam PDO com prepared statements e `ATTR_EMULATE_PREPARES = false` (`app/src/Core/Db.php`). Resultado: OK.
- Varredura de toda variável colocada dentro de SQL (`grep` em `app/src`, `app/cron`, `public_html`): os trechos montados no código são só (a) o escopo de acesso do `Acesso` (texto fixo + parâmetros), (b) listas `IN (?, ?, ...)` montadas com `array_fill`, (c) nomes de tabela escolhidos de listas fixas (`CampanhasController.php:48-53`, `PainelTrafego.php:321`, `MetaSync.php:538`), (d) `LIMIT/OFFSET` com número inteiro já convertido (`ContatoRepository::listar`, `TarefaRepository::listar`, `ConversaRepository::listar`, `NotificacaoRepository`, `Manutencao.php:43`). Resultado: OK.
- `ORDER BY` dinâmico: só em `TarefaRepository::condicaoAba` e vem de um `match` com valores fixos; a aba chega validada contra `TarefaRepository::ABAS`. Resultado: OK.
- Colunas dinâmicas: `OportunidadeRepository::atualizar` aceita só `[a-z_]+` e os nomes vêm do código; `ContatoRepository::criar/atualizar` filtra por `CAMPOS_EDITAVEIS`. Resultado: OK.
- `LIKE`: o termo passa por `ContatoRepository::escaparLike` (escapa `%`, `_` e `\`). Resultado: OK.
- Teste com aspas, `' OR 1=1-- `, números inválidos e listas `?x[]=` em `/leads`, `/contatos`, `/conversas/lista`, `/painel/trafego`, `/kanban`, `/tarefas`, `/api/novidades` e `POST /notificacoes/lidas` com `"1 OR 1=1"`: todas responderam 200/422 sem erro de banco, sem "SQLSTATE" e sem "Fatal error" na página e sem exceção nova no log. Evidência: `evidencias/csrf_sessao_arquivos_erros.txt`.
- Backup e restauração (Etapa 8): identificadores entre crases com crase dobrada (`Backup.php:199-202`), valores com escape do MySQL (`Backup.php:205-219`); a restauração só aceita SET fixos, `DROP TABLE IF EXISTS`, `CREATE TABLE` e `INSERT INTO` (`Backup.php:28`) e roda com `MYSQL_ATTR_MULTI_STATEMENTS = false` (`restaurar.php:249`). Resultado: OK.

### XSS (saída nas telas)
- Função `h()` com `ENT_QUOTES | ENT_SUBSTITUTE` (`helpers.php:6-9`). Toda saída `<?=` das views foi listada; as que não usam `h()` são números convertidos, ternários com texto fixo, `Csrf::campo()`, `url()`/`asset()` dentro de `h()` ou funções da própria view que já aplicam `h()` (`paineis/trafego.php:15-45`, `paineis/atendimento.php:14-31`, `conversoes/index.php:8-31`, `configuracoes/aba_saude.php:4-12`, `partials/painel_filtros.php:3-10`). Resultado: OK.
- JSON dentro de `<script type="application/json">`: `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` (`paineis/trafego.php:260`, `paineis/atendimento.php:144`). JSON em atributos `data-*` passa por `h()`. Resultado: OK.
- JavaScript: `conversas.js` e `campanhas.js` usam só `textContent`; `oportunidades.js` usa `innerHTML` apenas para limpar ou para o HTML da ficha que já vem escapado do servidor. Resultado: OK.
- Teste real: gravei `<img src=x id=xss_...>` no nome, cidade e observação do contato, título, arquiteto e concorrentes da oportunidade, tarefa, anotação, mensagem do WhatsApp, prévia da conversa, nome do usuário, observação da proposta e uma notificação com link `javascript:alert(1)`. Abri como gestor no navegador (Playwright) 12 telas mais o painel lateral do Kanban: nenhum elemento injetado apareceu, nenhum `alert` disparou, nenhum link `javascript:` e nenhum erro de console. Evidência: `evidencias/xss_gestor.txt`.
- Links das notificações: sempre montados com `url()` (prefixo do próprio sistema), então `javascript:` vira caminho interno. Resultado: OK.

### CSRF
- Todo POST passa por `Csrf::exigir()` no roteador antes da ação (`Roteador.php:29`), com `hash_equals` (`Csrf.php:25`). Webhook não usa CSRF (é protegido pela assinatura).
- Teste: POST sem token e com token errado em `/oportunidades/criar` → 403; `/sair` sem token → 403; `/login` sem token → 403; `GET /sair` → 405 (sair só por POST). Evidência: `evidencias/csrf_sessao_arquivos_erros.txt`.
- O instalador confere o token CSRF também (`install.php:55`). Resultado: OK.

### Controle de acesso em todas as rotas de `public_html/index.php`
- Rotas sem login: só `/login`, `/esqueci-senha`, `/redefinir-senha` (`index.php:20`). Todas as outras chamam `Auth::exigirLogin()` antes de despachar (`index.php:129-131`). Teste sem login: `/`, `/kanban`, `/leads/exportar`, `/conversas/midia/9`, PDF de proposta, `/api/novidades`, `/alertas`, `/configuracoes?aba=saude` → 303 para `/login`; `/alertas` pedindo JSON → 401. Resultado: OK.
- Rotas só do gestor (configurações e todas as abas, inclusive Saúde do sistema, WhatsApp, Anúncios Meta, Conversões, Metas, Campanhas, Usuários, corrigir atribuição, mesclar e excluir LGPD): cada ação chama `Acesso::exigirGestor()` (conferido em todos os controllers). Teste como vendedor: 10 telas do gestor → 403 e 11 POSTs → 403. Resultado: OK.
- Rotas do vendedor: oportunidade, ficha parcial, dados, mover, ambientes, propostas, PDF, anotações, contato, conversa, mensagens antigas, envio, encerrar, "não é lead", mídia, tarefas, busca, Kanban, atualizações do Kanban, leads, CSV, finalizados, painéis e CSV dos painéis: todas usam `OportunidadeRepository::buscar`, `ConversaRepository::buscar`, `TarefaRepository::buscar` ou os escopos do `Acesso`. Resultado: OK depois das 2 correções abaixo.
- Cache dos painéis: a chave inclui o perfil, o ID do vendedor e se vê o financeiro (`PainelCache.php:46-52`), então o vendedor nunca recebe o resultado calculado para o gestor. Resultado: OK.

### IDOR (vendedor trocando o ID na URL)
- Veja a seção 3 (simulação do vendedor). Em resumo: 40 oportunidades, 40 conversas, todas as 39 mídias, todos os 5 PDFs de proposta, 30 tarefas e 30 contatos de outros usuários → todos 404; controle positivo com os registros do próprio vendedor → 200.

### Upload
- PDF de proposta (`Propostas.php:10-38`): tipo real pelo conteúdo (`finfo` = `application/pdf` e início `%PDF-`), máximo 10 MB, nome aleatório de 32 caracteres, gravado em `app/storage/propostas/` (fora da pasta pública), servido só com login e escopo e com `Content-Security-Policy: sandbox`, `nosniff` e `Cache-Control: private, no-store` (`OportunidadesController.php:192-208`).
- Teste: HTML com extensão .pdf → 422; PHP com extensão .pdf → 422; arquivo .php → 422; 11 MB → 413 com aviso do limite; arquivo PDF que também contém HTML → aceito, mas entregue como `application/pdf` com `sandbox` e `nosniff` (o navegador não executa script na origem do CRM). Evidência: `evidencias/upload.txt`.
- Anexo do WhatsApp (`WhatsappMidia.php:80-102` e `187-211`): tipo real por `finfo`, lista fechada do que pode ser enviado, limites por tipo, nome aleatório, fora da pasta pública; o nome exibido usa a extensão do tipo real. Mídia servida com `default-src 'none'; sandbox`, `nosniff` e nome limpo (`WhatsappMidia.php:224-279`). Resultado: OK (conferido no código; o envio real à Meta não foi feito).

### Cabeçalhos de segurança
- Páginas (PHP, `Resposta.php:19-49`): `Content-Security-Policy` com nonce por resposta e sem `unsafe-inline`, `frame-ancestors 'none'`, `form-action 'self'`, `base-uri 'self'`, `object-src 'none'`; `X-Frame-Options: DENY`; `X-Content-Type-Options: nosniff`; `Referrer-Policy: same-origin`; `Permissions-Policy`; `Cache-Control: no-store, private`; `Strict-Transport-Security: max-age=31536000` quando em HTTPS. Conferido na resposta real de `/login`.
- `.htaccess` da pasta pública: força HTTPS, bloqueia arquivos ocultos, a pasta `app`, extensões sensíveis e `config.php`/`caminho_app.php`, e repete `nosniff`, `X-Frame-Options`, `Referrer-Policy` e `X-Robots-Tag` para tudo (inclusive respostas JSON, conferido em `/alertas`).
- `app/.htaccess` e `app/storage/.htaccess`: `Require all denied`; a pasta de backups ganha o próprio `.htaccess` (`Backup.php:43-45`).

### Cookies de sessão e login
- Cookie `crm_sessao` com `secure; HttpOnly; SameSite=Lax` (conferido no cabeçalho real), `session.use_strict_mode=1` e `use_only_cookies=1` (`Sessao.php:14-35`).
- Teste de fixação: um ID de sessão inventado no cookie é recusado (o servidor cria outro); no login o ID muda (`Auth.php:126`, `Sessao::regenerar`). Evidência: `evidencias/csrf_sessao_arquivos_erros.txt`.
- Cookie "lembrar de mim": `secure`, `HttpOnly`, `SameSite=Lax`, seletor + validador com hash e troca a cada uso (`Auth.php`).
- Senhas: `password_hash` (bcrypt, prefixo `$2y$` conferido no banco), regras de 8+ caracteres com maiúscula, minúscula e número.
- Limite de tentativas: 5 erros bloqueiam a conta por 15 min (teste: a 5ª tentativa já mostra o bloqueio e a senha certa durante o bloqueio não entra); 21 tentativas por IP em 15 min. Evidência: `evidencias/login_bloqueio.txt`.
- Redefinição de senha: token de 64 caracteres, só o hash no banco, vale 1 hora, uso único com proteção contra corrida (`SenhaTokenRepository.php`), mesma resposta para e-mail existente ou não, limite de 5 pedidos por hora por IP. Trocar a senha derruba as outras sessões e os "lembrar de mim".

### Erros e logs
- `display_errors` segue `app.debug`, que é `false` no `config.php` gerado (`bootstrap.php:32`, `install.php:119`); erro não tratado mostra página genérica. Teste com parâmetros inválidos: nenhuma mensagem técnica na tela.
- Logs: `Log` apaga quebras de linha e mascara "Duplicate entry", números de 10 a 13 dígitos e e-mails (`Log.php:38-40`; testado de novo nesta revisão). Varredura dos logs da cópia local: nenhum `access_token`, `Bearer`, token `EAA...` ou senha; nenhum e-mail. Uma linha antiga de 07/12 (anterior à máscara atual) tem um telefone de teste: está só na cópia local. Evidência: `evidencias/logs_varredura.txt`.
- Telas de configuração e Saúde do sistema: conferi por programa que nenhum dos segredos do `app/config.php` (senha do banco, chave do app, tokens e app secret) aparece no HTML de Saúde, WhatsApp, Anúncios Meta, Conversões e /conversoes. Evidência: `evidencias/segredos_nas_telas.txt`.

### install.php
- Já instalado: responde 403 "Instalador bloqueado" porque existe `app/storage/instalado.lock` (teste: `GET /install.php` → 403).
- Se o arquivo não for apagado e o `instalado.lock` sumir: ainda é preciso a chave de instalação que só existe no servidor (`app/storage/instalacao.chave`) e o instalador recusa banco que já tem tabelas (`install.php:97-102`), então não dá para reinstalar por cima. Mesmo assim, apagar o `install.php` continua obrigatório (está no guia).
- Requisitos: agora confere também a extensão zlib (correção 3).

### Arquivos sensíveis pela web
- Teste: `/app/config.php`, `/app/storage/logs/`, `/caminho_app.php`, `/.git/config`, `/.htaccess`, `/README.md`, `/index.php.bak`, `/composer.json`, `/x.sql`, `/webhooks/`, `/assets/` e `/assets/js/` (listagem de pasta) → todos 403; `/robots.txt` → 200 (esperado). Evidência: `evidencias/csrf_sessao_arquivos_erros.txt`.
- Na cópia local: `app/config.php` com permissão 600, pasta de backups 700 e arquivos de backup 600, sessões em pasta 700.
- Na Hostinger o `app/` fica fora de `public_html` (guia de publicação); o `.htaccess` também bloqueia `app/` se for enviado por engano.

### Redirecionamento aberto
- `redirecionar()` só aceita caminho que começa com uma barra e não com duas, e sempre monta a URL com `app.url` (`helpers.php:72-79`). Os campos "voltar" aceitam só `/campanhas`, `/configuracoes` e `/conversoes` (`CampanhasController.php:202`, `ConversoesController.php:233`). O login não tem parâmetro de destino. Resultado: OK.

### Scripts de linha de comando
- `app/cron/run.php`, `migrate.php`, `backup.php`, `restaurar.php` e `ferramentas/seed_paineis.php` recusam execução fora da linha de comando (`PHP_SAPI !== 'cli'` → 403). Além disso ficam fora da pasta pública. Resultado: OK.

### Webhook (`public_html/webhooks/whatsapp.php`)
- Assinatura `X-Hub-Signature-256` obrigatória, HMAC-SHA256 do corpo bruto comparado com `hash_equals`; sem app secret configurado, tudo é recusado (`WhatsappWebhook.php:28-35`).
- Limite de 3 MB pelo cabeçalho e pela leitura; JSON com mais de 64 níveis recusado.
- Resposta rápida: grava em `webhook_log`, responde 200 e só depois processa (`litespeed_finish_request`) ou deixa para o cron.
- Verify token comparado com `hash_equals`; o `hub.challenge` só é devolvido se tiver letras, números, `_` e `-`.
- Teste: sem assinatura → 403; assinatura errada → 403; sem o prefixo `sha256=` → 403; assinatura certa com corpo alterado → 403; assinatura certa → 200 em 0,007 s; 3 MB + 1 byte → 413 (também com envio em partes, sem Content-Length); verify token errado ou ausente → 403; token certo → 200 devolvendo o challenge; challenge com HTML → 403; PUT → 405. Evidência: `evidencias/webhook.txt`.

### Código novo da Etapa 8
- `backup.php` e `restaurar.php`: só CLI, travas de arquivo e de banco, `umask(0077)`, arquivos fora da pasta pública, restauração confere o arquivo inteiro antes de mudar o banco e só aceita os comandos do próprio formato. Resultado: OK.
- `Backup.php`: rotação apaga só nomes no padrão e não segue links; empacota mídia e propostas sem seguir links. Resultado: OK.
- `Manutencao.php`: apaga só `webhook_log` processado com mais de 30 dias, notificações lidas com mais de 90 dias e logs `app-AAAA-MM-DD.log`/`emails.log` com mais de 30 dias, em lotes. Resultado: OK.
- `SaudeSistema.php` e `aba_saude.php`: só leitura, só gestor (a aba fica dentro de `ConfiguracoesController::index`, que chama `exigirGestor`), nunca mostra token (só "preenchido sim/não" e o resultado do último teste); toda saída escapada. Teste: vendedor → 403. Resultado: OK.
- Mudança no `app.js` (rolagem da faixa de abas): só mexe em `scrollLeft`, sem dado do servidor. Resultado: OK.

## 2. O que foi corrigido

### Correção 1 — Importante: tarefa antiga mostrava o lead de outro vendedor
- Onde: `app/src/Repository/TarefaRepository.php`, função `escopo()` (linha 47).
- Problema: o escopo das tarefas olhava só o responsável da tarefa (`tarefas.usuario_id`). Se um lead passa do vendedor A para o vendedor B, as tarefas pendentes continuam com A (`OportunidadeRepository::aoTrocarVendedor`, linha 99, move só as conversas). A então continuava vendo nome do cliente, link da conversa e ID da oportunidade de B, e podia concluir e reabrir a tarefa. Hoje ainda não existe tela de distribuição, mas qualquer troca de vendedor (futura tela ou ajuste no banco) abre esse caminho.
- Antes (prova): tarefa E8S 120175 do vendedor 4 ligada à oportunidade 33874 do vendedor 5 → `/tarefas?aba=hoje` do vendedor 4 mostrava "E8S Cliente Outro" em 3 linhas; `POST /tarefas/120175/concluir` → 200 devolvendo o nome do cliente. Evidência: `evidencias/correcoes_ANTES.txt`.
- Correção: para quem não é gestor, a tarefa só aparece se não tiver oportunidade ou se a oportunidade estiver no escopo do vendedor (mesma regra das conversas). O gestor continua vendo tudo.
- Depois (prova): o nome aparece em 0 linhas, a tarefa 120175 some da lista, concluir e reabrir → 404; o gestor continua vendo a 120175 e a 120174; as tarefas próprias do vendedor (190 e 191) continuam aparecendo. Evidência: `evidencias/correcoes_DEPOIS.txt`.

### Correção 2 — Importante: filtro de cidades mostrava cidades de leads de outros vendedores
- Onde: `app/src/Repository/ContatoRepository.php`, função `cidades()` (linha 78), usada no filtro da tela Contatos.
- Problema: a lista de cidades vinha de todos os contatos, sem o escopo do vendedor.
- Antes (prova): vendedor 4 em `/contatos` via "E8S Cidade" (que só existe no contato do vendedor 5) e 8 cidades no filtro.
- Correção: para quem não é gestor, só cidades de contatos com oportunidade do próprio vendedor.
- Depois (prova): "E8S Cidade" não aparece (0) e o vendedor vê 1 cidade; o gestor continua com as 8. Evidência: `evidencias/correcoes_ANTES.txt` e `evidencias/correcoes_DEPOIS.txt`.

### Correção 3 — pedido do squad: instalador confere a extensão zlib
- Onde: `public_html/install.php`, linhas 29-30.
- Motivo: o backup diário grava e lê o banco com `gzopen` (`Backup.php:113` e `232`). Sem zlib o backup falharia só depois da instalação.
- Antes: a lista era `pdo_mysql, curl, mbstring, fileinfo, openssl` (`evidencias/install_requisitos_ANTES.txt`).
- Depois: a tela de requisitos mostra "Extensão zlib => OK" (testado numa cópia temporária sem `config.php`, já apagada; `evidencias/install_requisitos_DEPOIS.txt`).

### Conferências depois das correções
- `php -l` sem erro nos 3 arquivos alterados.
- Bateria de IDOR e de áreas do gestor repetida: nenhum dado do outro vendedor e todos os 403/404 iguais aos de antes.
- Regressão no navegador (Playwright) com gestor e vendedor, em 1366x768 e 390x844: Início, Kanban, Leads, Contatos, Tarefas, Conversas, Painel de tráfego e Painel de atendimento (e, para o gestor, Saúde do sistema, Campanhas e Conversões) → todas HTTP 200, 0 erro de console e sem rolagem lateral. Evidência: `evidencias/regressao_navegador.txt` e `evidencias/prints/`.
- O diff exato das correções está em `evidencias/correcoes.diff`.

## 3. Simulação do vendedor

Usuário: vend.rev@teste.local (ID 4, perfil vendedor). Dados "de outro vendedor" criados para o teste (prefixo E8S, lista na seção 6). Cada linha: tentativa → resultado.

### No navegador (Playwright)
- Menu do vendedor → só Início, Conversas, Kanban, Leads, Tarefas, Painel de tráfego e Painel de atendimento (sem Campanhas, Conversões e Configurações).
- URL direta `/configuracoes?aba=saude` → 403 "Acesso negado" (print `prints/vendedor_1366_configuracoes_saude_403.png`).
- URL direta `/campanhas`, `/conversoes`, `/usuarios` → 403 "Acesso negado".
- URL direta `/oportunidades/33874` (do vendedor 5) → 404 "Oportunidade não encontrada".
- URL direta `/conversas?c=30583` (do vendedor 5) → a caixa de entrada abre sem essa conversa e sem o nome do cliente.
- URL direta da mídia `/conversas/midia/60805` → 404; PDF `/oportunidades/33874/propostas/128/arquivo` → 404.

### Por requisição, contra os dados do vendedor 5 (`evidencias/idor_vendedor.txt`)
- Ficha da oportunidade, ficha parcial e PDF da proposta → 404.
- Contato 30907 → 404; busca rápida de contatos e de oportunidades por "E8S" → só os dados do próprio vendedor.
- Conversa 30583 (JSON) e mensagens antigas → 404; lista de conversas com busca → sem a conversa; mídia 60805 e mídia 9 (de outra conversa) → 404; polling `/api/novidades` pedindo a conversa 30583 → só "conversa removida".
- Leads, CSV de leads, Kanban e atualizações do Kanban filtrando por "E8S" → só os registros do próprio vendedor; Kanban com `vendedor=5` na URL → nenhum cartão do vendedor 5.
- POST em dados, mover etapa, anotação, ambiente e proposta da oportunidade 33874 → 404; corrigir atribuição → 403.
- POST concluir/reabrir/editar a tarefa 120174 e criar tarefa na oportunidade 33874 → 404.
- POST enviar mensagem, encerrar e "não é lead" na conversa 30583 → 404.
- POST salvar o contato 30907 → 404; mesclar e excluir LGPD → 403.
- POST marcar notificações de outros IDs como lidas → 0 marcadas (só as do próprio usuário).
- Tarefa antiga do vendedor 4 num lead que passou para o vendedor 5 → mostrava o lead (corrigido; ver Correção 1).
- Filtro de cidades em Contatos → mostrava cidade de lead de outro (corrigido; ver Correção 2).

### Em lote, com IDs de outros usuários tirados do banco (`evidencias/idor_vendedor_lote.txt`)
- 40 oportunidades ao acaso → 40 × 404.
- 40 conversas ao acaso (JSON) → 40 × 404.
- Todas as 39 mídias baixadas de conversas de outros → 39 × 404.
- Todos os 5 PDFs de proposta de outros → 5 × 404.
- 30 tarefas de outros (POST concluir) → 30 × 404.
- 30 contatos de outros → 30 × 404.
- Controle positivo com os registros do próprio vendedor: 5 oportunidades, 5 conversas e 5 mídias → todos 200.

### Financeiro e configurações (`evidencias/vendedor_financeiro_config.txt`)
- Início, Painel de tráfego (padrão e 90 dias), Painel de atendimento, Kanban, Leads, Finalizados, Tarefas, Conversas e Contatos: nenhum valor de investimento, custo por venda, custo por lead ou ROAS. A única ocorrência da palavra "investimento" é o texto fixo de lista vazia "Nenhuma venda nem investimento por linha neste período." (`paineis/trafego.php:217`), sem número.
- Os dados dos gráficos (JSON da página `/painel/trafego?periodo=90`) do vendedor têm 0 ocorrência de investimento, custo ou ROAS; o mesmo JSON do gestor tem 90 ocorrências de investimento (prova de que o teste enxerga o campo quando ele existe).
- CSV do painel de tráfego (indicadores, funil, campanhas, diário, linhas): nenhuma coluna de investimento, custo ou ROAS.
- CSV "por vendedor" do painel de atendimento → 404 para o vendedor.
- Configurações (todas as abas, inclusive Saúde do sistema), Campanhas, Conversões, Usuários → 403; 11 POSTs de configuração, campanhas, conversões e usuários → 403.

## 4. Melhorias não feitas (só listadas)

- CSP: em produção o `script-src` libera o host inteiro `https://cdn.jsdelivr.net` (`Resposta.php:29`); os scripts têm SRI, mas a política aceitaria qualquer pacote desse host. Dá para restringir ao caminho das bibliotecas usadas. Dono: 02/10.
- Log: o mascaramento pega só números corridos de 10 a 13 dígitos (`Log.php:39`); um telefone com espaços ou hífen ("+55 11 98765-4321") passa sem máscara (testado nesta revisão). Na varredura dos logs da cópia local não há nenhum telefone formatado (busca por "+55 DD" e "(DD) 9XXXX-XXXX": 0). Dono: 10.
- Log: cada GET errado no webhook grava uma linha "verificação recusada" sem limite (`WhatsappWebhook.php:23`); o POST já tem limite por minuto. Dono: 10.
- Contatos: a coluna "oportunidades" da lista conta também as de outros vendedores (`ContatoRepository.php:70`); mostra só o número, nunca os dados. Dono: 07.
- Duplicidade: criar contato ou oportunidade com um WhatsApp que já é de outro vendedor responde 409 com o ID existente (`ContatosController.php:53-54`, `OportunidadesController.php:20-21`). O vendedor não consegue abrir esse ID (404), mas fica sabendo que o número já é lead. É a regra de deduplicação; decidir com a usuária se a mensagem deve omitir o ID. Dono: 09 (decisão) e 10.
- Login: a mensagem "Acesso bloqueado" depois de 5 erros só aparece para e-mail que existe (`Auth.php:78-84`), o que permite descobrir e-mails cadastrados com 5 tentativas. Dono: 10.
- Login: um login certo zera o limite por IP (`Auth.php:92`, decisão da Etapa 2 para loja com vários vendedores no mesmo IP). O bloqueio por conta continua valendo. Dono: 09 (decisão).
- Instalador: em falha mostra o texto da exceção (`install.php:181`). Só acontece antes de instalar. Dono: 10.
- Painel de tráfego do vendedor: trocar o texto de lista vazia para não citar "investimento" (`paineis/trafego.php:217`). Dono: 07.
- Troca de vendedor (futura tela de distribuição): decidir com a usuária se as tarefas pendentes passam para o novo vendedor. Hoje, depois da Correção 1, elas ficam visíveis só para o gestor. Dono: 09 (decisão) e 10.

## 5. Riscos que dependem da Hostinger

- `display_errors`: o sistema desliga em tempo de execução, mas um erro de sintaxe antes do `bootstrap.php` apareceria se o PHP da hospedagem estiver com `display_errors` ligado. Conferir em hPanel > Avançado > Configuração do PHP que `display_errors` está desligado.
- `app/` fora de `public_html`: é o que garante que `config.php`, logs, mídia, propostas e backups não sejam servidos. Conferir no Gerenciador de arquivos depois de publicar e testar `https://crm.mobihauss.com.br/app/config.php` (deve dar 403 ou 404).
- `install.php`: apagar depois de instalar (o bloqueio por `instalado.lock` é a segunda barreira).
- HTTPS: o redirecionamento do `.htaccess` e o HSTS dependem do SSL ativo no subdomínio.
- LiteSpeed: a resposta rápida do webhook usa `litespeed_finish_request`; sem ela o processamento fica para o cron de 5 min. O `.htaccess` precisa estar sendo lido (`mod_rewrite` e `mod_headers` do LiteSpeed).
- IP do visitante: o limite de tentativas usa `REMOTE_ADDR`. Se um CDN ou proxy (ex.: Cloudflare) for colocado na frente, todos os acessos podem vir do mesmo IP e o limite por IP fica compartilhado.
- E-mail: usar `email.modo = smtp` em produção. O modo `log` grava o e-mail inteiro em `storage/logs/emails.log`, inclusive o link de redefinição de senha (na cópia local há 5 links desse tipo, só de teste).
- Backups: ficam no mesmo servidor (`app/storage/backups`). Manter os backups automáticos da Hostinger e, se possível, baixar uma cópia de vez em quando.
- Permissões: `app/config.php` 600 e `app/storage` gravável só pelo usuário do PHP, como no guia de publicação.

## 6. Dados de teste criados (prefixo E8S, só na cópia local `crm_teste`)

- Usuário ID 5 "E8S Vendedor Outro" (e8s.outro@teste.local, perfil vendedor, mesma senha de teste).
- Contato 30907 "E8S Cliente Outro", oportunidade 33874, conversa 30583, mensagens 60804 (texto) e 60805 (imagem), tarefa 120174, proposta 128, anotação 56: todos do vendedor 5.
- Tarefa 120175 do vendedor 4 ligada à oportunidade 33874 (simula lead que mudou de vendedor).
- Contato 30908 e oportunidade 33875 do vendedor 4, com a proposta 129 (PDF de teste do upload).
- Notificação 152989 para o gestor (teste de XSS e de link `javascript:`).
- Arquivos: `app/storage/midia/2026/12/e8e8e8e8e8e8e8e8e8e8e8e8e8e8e801.png`, `app/storage/propostas/2026/12/e8e8e8e8e8e8e8e8e8e8e8e8e8e8e801.pdf` e `app/storage/propostas/2026/12/e7bc5c38d86376683a7b6d4bcc482e5b.pdf`.
- Os registros do vendedor 5, a notificação 152989 e a tarefa 120175 têm textos com `<img src=x id=xss_...>` para o teste de XSS.
- Nada foi apagado. A exclusão desses dados fica para quando a usuária confirmar.

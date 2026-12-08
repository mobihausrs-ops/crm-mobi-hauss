# CRM Mobi Hauss

CRM próprio da Mobi Hauss. Mostra quanto cada real investido em anúncio virou venda: anúncio → conversa no WhatsApp → lead qualificado → orçamento → venda. Depois devolve essas conversões para a Meta.

- Tecnologia: PHP 8.1 ou mais novo (testado em 8.3), MySQL 8+ ou MariaDB 10.6+ (InnoDB, utf8mb4) e PDO. As migrations rodam iguais nos dois (testadas em MySQL 8.0, MariaDB 10.6 e 10.11).
- Sem framework, sem Composer e sem build.
- Tela: Bootstrap 5.3.9, Bootstrap Icons, SortableJS e Chart.js, carregados do jsDelivr com SRI.
- Hospedagem: Hostinger compartilhada (plano Business, LiteSpeed), no subdomínio crm.mobihauss.com.br.
- Telas atualizadas por consulta periódica (polling), sem WebSocket.
- Estado detalhado (tabelas, rotas, regras e pendências): [ESTADO_DO_PROJETO.md](ESTADO_DO_PROJETO.md).

## O que o sistema faz

1. **Início**: vendas do mês contra a meta, ROAS do mês (só gestor) e conversas sem resposta.
2. **Conversas**: caixa de entrada do WhatsApp Cloud API, com Coexistência com o app WhatsApp Business.
3. **Kanban**, **Leads** e **Tarefas**:
   - funis Planejados e Série;
   - ficha da oportunidade;
   - ambientes e propostas em PDF;
   - follow-ups automáticos;
   - alerta de lead sem atendimento.
4. **Painel de tráfego** e **Painel de atendimento**: investimento, custos e ROAS (só gestor), tempo de resposta e motivos de perda.
5. Só para o gestor:
   - **Campanhas**: dados da Meta Marketing API;
   - **Conversões**: fila da API de Conversões;
   - **Configurações**.
6. Perfis:
   - o gestor vê tudo;
   - o vendedor vê só os próprios registros e nunca vê investimento, custo por venda nem ROAS. Isso é aplicado pelo filtro central `Acesso`.

## Estrutura de pastas

```
public_html/              pasta pública do subdomínio
  index.php               roteador (todas as rotas)
  install.php             instalador (apagar depois de instalar)
  caminho_app.php         diz onde fica app/bootstrap.php
  .htaccess               HTTPS, bloqueios e roteamento
  robots.txt
  assets/css, assets/js   estilo e scripts
  webhooks/whatsapp.php   webhook do WhatsApp (Meta)
app/                      FORA da pasta pública
  bootstrap.php           autoload, configuração, erros
  config.exemplo.php      modelo do config.php (sem segredos)
  config.php              criado pelo instalador; nunca vai para o Git
  src/Core                classes base (Db, Auth, Acesso, Csrf...)
  src/Repository          acesso às tabelas
  src/Service             regras de negócio e integrações
  src/Controller          ações das telas
  views/                  telas
  migrations/             001_... a 013_... (SQL numerado)
  cron/                   run.php, migrate.php, backup.php, restaurar.php
  storage/                logs, sessões, cache, mídias, propostas, backups
ferramentas/              só para cópia local (nunca publicar)
docs/                     guia de publicação, manual e relatório de segurança
```

## Como instalar

Resumo:

1. Envie `app/` para fora da pasta pública e o conteúdo de `public_html/` para a pasta do subdomínio.
   - Se `app/` não ficar ao lado da pasta pública, ajuste `public_html/caminho_app.php`.
2. Crie um banco MySQL vazio no hPanel (MySQL 8+ ou MariaDB 10.6+). A instalação é do zero: o instalador roda todas as migrations, da 001 em diante, em ordem, nesse banco vazio.
3. Ative o SSL e o PHP 8.3. Confira as extensões pdo_mysql, mbstring, curl, fileinfo e openssl.
4. Abra `https://crm.mobihauss.com.br/install.php` e informe:
   - a chave do arquivo `app/storage/instalacao.chave`;
   - os dados do banco;
   - a URL;
   - o gestor.
5. Apague `install.php`.
6. Preencha os segredos em `app/config.php` (veja "Onde ficam os tokens" abaixo).
7. Crie o cron único do `run.php` (veja "Crons").

Passo a passo completo, com as telas do hPanel e da Meta e as fontes oficiais: [docs/GUIA_PUBLICACAO_HOSTINGER.md](docs/GUIA_PUBLICACAO_HOSTINGER.md).

## Como atualizar

1. Faça backup antes:
   - backup manual da Hostinger;
   - cópia datada dos arquivos que vão mudar, fora da pasta pública.
2. Envie os arquivos novos.
3. Aplique as migrations novas:

   ```
   php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/migrate.php
   ```

   - O script aplica só as pendentes, cada uma uma única vez (tabela `migrations`), com trava contra duas execuções.
   - Sem SSH: crie um cron temporário com esse comando, clique em "Run now", leia "View Output" e apague o cron.
4. Regras para migrations novas:
   - arquivo `app/migrations/NNN_nome.sql`;
   - **nunca** altere uma migration já entregue: crie outra;
   - o SQL precisa rodar igual em MySQL 8 e MariaDB 10.6+: nada de sintaxe exclusiva do MariaDB (`ADD COLUMN IF NOT EXISTS`, `DROP INDEX IF EXISTS` e similares); antes de cada ALTER, confira em `information_schema` e altere só o que falta (modelo na `011_posvenda_agenda.sql`; regra completa no topo de `app/src/Service/Migrador.php`); `CREATE TABLE IF NOT EXISTS` vale nos dois;
   - sem `DELIMITER` nem procedure (o Migrador divide o arquivo por `;`);
   - confira com `php ferramentas/conferir_migrations.php` (falha se a regra for quebrada).

## Crons

Na Hostinger fica **um único cron**, a cada 5 minutos:

`*/5 * * * * /usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/run.php`

O agendador em PHP (`app/src/Service/Agendador.php`) decide o que roda, sempre no fuso **America/Sao_Paulo**. O fuso do servidor e do cron (a Hostinger usa UTC) não importa, e nenhum horário é convertido à mão.

1. A cada 5 minutos: fila do webhook do WhatsApp, mídias, mensagens presas em "enviando", automações e alertas, API de Conversões, painéis.
2. Agenda (horário de Brasília), cada rotina diária uma vez por dia; se o cron estava parado no horário, roda assim que voltar; falha tenta de novo em 1 h:
   - 3h: backup do banco e dos arquivos (14 dias);
   - 4h: limpeza diária (`webhook_log` processado > 30 dias, `mensagem_status` > 90 dias, notificações lidas > 90 dias, logs > 30 dias);
   - 6h: insights da Meta, com releituras às 8h, 11h, 14h, 17h e 20h;
   - a cada 6 h: estrutura da Meta;
   - 7h30: resumo por e-mail (horário em Configurações > Automações).
3. Cada rotina grava a última execução (`agenda_<rotina>_em`) e o dia em que rodou (`agenda_<rotina>_dia`).
4. Sem agendamento: `app/cron/migrate.php` (só em atualização) e `app/cron/backup.php` (backup na hora, conta como o do dia).
5. Só rodam pela linha de comando e têm trava contra execução dupla.

A última execução aparece em Configurações > Automações e em Configurações > Saúde do sistema (quadro "Agenda das rotinas").

## Integrações e onde ficam os tokens

Todo segredo fica **só** em `app/config.php`:

- o arquivo é criado pelo instalador com permissão 600 e está no `.gitignore`;
- quem preenche é a usuária, direto pelo Gerenciador de arquivos;
- nunca no Git, no chat, na tela ou no log;
- as telas mostram só "preenchido" ou "não preenchido";
- o modelo sem valores é `app/config.exemplo.php`.

1. **E-mail SMTP** (recuperação de senha, alertas e resumo diário), bloco `email`:
   - `smtp_host` (smtp.hostinger.com), `smtp_porta` (465 SSL ou 587 STARTTLS), `smtp_usuario`, `smtp_senha` e `remetente`;
   - o modo `log` grava os e-mails em `storage/logs/emails.log` e serve só para teste.
2. **WhatsApp Cloud API**, bloco `whatsapp`:
   - `token` (token permanente do usuário do sistema) e `app_secret` (assina o webhook);
   - os IDs (Phone number ID, WABA ID, App ID), a versão da API e o verify token ficam no banco, em Configurações > WhatsApp;
   - webhook: `https://crm.mobihauss.com.br/webhooks/whatsapp.php`;
   - campos assinados: `messages`, `smb_message_echoes`, `history`, `smb_app_state_sync`, `account_update`.
3. **Meta Marketing API** (só leitura), bloco `meta_ads`:
   - `token`, de usuário do sistema com `ads_read`;
   - conta de anúncios, versão e action_type ficam em Configurações > Anúncios Meta.
4. **API de Conversões** (Business Messaging), bloco `conversoes`:
   - `dataset_id` e `token`, de usuário do sistema com `whatsapp_business_management` e `whatsapp_business_manage_events`;
   - eventos, nomes, versão e prazo ficam em Configurações > Conversões;
   - só o `ctwa_clid` e o ID da WABA são enviados; telefone, nome e e-mail nunca são enviados.
5. `graph_base`, nos três blocos da Meta, fica sempre `https://graph.facebook.com`. Ele só muda em teste local.
6. Bloco `db`: dados do banco, gravados pelo instalador.
7. `app.chave`: gerada pelo instalador.
8. `app.debug`: fica `false` no servidor.
9. Servidor instalado antes das Etapas 5 e 6: acrescente à mão os blocos `meta_ads` e `conversoes` ao `app/config.php`, copiando de `config.exemplo.php` com os valores vazios.

## Backup e restauração

1. **Backup do CRM**: todo dia às 3h (horário de Brasília), pelo agendador do `run.php`; `app/cron/backup.php` roda o mesmo backup à mão. Grava em `app/storage/backups/`, fora da pasta pública:
   - `crm-banco-AAAA-MM-DD.sql.gz`: o banco, em PHP puro (sem `mysqldump`). Precisa da extensão zlib;
   - `crm-arquivos-AAAA-MM-DD.zip`: as pastas `storage/midia` e `storage/propostas`. Sai como `.tar.gz` se o PHP não tiver a extensão zip.
   - Guarda 14 dias.
   - O resultado aparece em Configurações > Saúde do sistema.
2. **Restaurar**:
   - primeiro, só conferir: `php app/cron/restaurar.php --arquivo=CAMINHO --conferir`;
   - depois, restaurar: `php app/cron/restaurar.php --arquivo=CAMINHO --confirmo`;
   - `--banco=NOME` restaura em outro banco, por exemplo um de teste.
   - Restaurar apaga e recria as tabelas do backup. Faça antes um backup do estado atual e pare o cron do `run.php`. Passo a passo no topo de `restaurar.php` e na parte 12 do guia.
3. **Hostinger**: mantenha os backups automáticos diários do plano. Ficam em hPanel → Files → Backups.

## Testes locais

1. Cópia local usada nas etapas:
   - Apache com HTTPS e MariaDB 10.11;
   - instalação do zero conferida também em MySQL 8.0 e MariaDB 10.6 (contêineres locais), com o servidor embutido do PHP;
   - o `public_html/.htaccess` foi testado só no Apache; no LiteSpeed da Hostinger ele precisa ser conferido na publicação.
2. Instale pela própria tela `install.php`, com um banco vazio.
   - Em `localhost` ou `127.0.0.1`, a URL pode ser `http://`.
3. Para não chamar a Meta real:
   - aponte o `graph_base` de cada bloco para um simulador em `http://127.0.0.1:PORTA`;
   - nos blocos `meta_ads` e `conversoes`, o código só aceita http para localhost e 127.0.0.1;
   - o bloco `whatsapp` não tem essa trava: no servidor, ele precisa ficar em `https://graph.facebook.com`.
4. Para não enviar e-mail de verdade: `email.modo = 'log'`.
5. Rode o cron à mão: `php app/cron/run.php`.
   - Rodar duas vezes seguidas não duplica nada.
6. Dados de carga dos painéis (só na cópia local):
   - comando: `php ferramentas/seed_paineis.php --confirmo-copia-local`;
   - ele recusa rodar se `app.url` não for localhost;
   - `--apagar` remove o que criou.
7. Conferência rápida de sintaxe: `php -l` em cada arquivo alterado.
8. Telas: testar em 390x844, 1366x768 e 1366x625.

Os roteiros e as provas de cada etapa estão em [ESTADO_DO_PROJETO.md](ESTADO_DO_PROJETO.md).

## Documentos

- [docs/GUIA_PUBLICACAO_HOSTINGER.md](docs/GUIA_PUBLICACAO_HOSTINGER.md): publicação passo a passo.
- [docs/MANUAL_USUARIO.md](docs/MANUAL_USUARIO.md): manual de 1 página para a equipe.
- [docs/RELATORIO_SEGURANCA.md](docs/RELATORIO_SEGURANCA.md): revisão de segurança.

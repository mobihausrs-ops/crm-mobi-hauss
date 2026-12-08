# Guia de publicação do CRM Mobi Hauss na Hostinger

Para quem é: a pessoa que vai colocar o CRM no ar em crm.mobihauss.com.br, pelo painel da Hostinger (hPanel) e pelo painel da Meta.

Este guia só explica o caminho. Nada aqui foi executado no servidor.

Como ler:

- Cada caminho de tela vem de uma página oficial da Hostinger ou da Meta. O link está no fim de cada parte.
- O que não deu para confirmar na documentação está marcado como **conferir no painel**.
- O que vem do código do CRM diz o nome do arquivo.
- Senhas e tokens: quem digita é sempre você, direto no painel ou no arquivo `app/config.php`. Nunca mande nenhum deles por chat, e-mail ou print.
- O roteiro de aceite (anúncio real → mensagem → venda → evento na Meta) não está neste guia. Ele fica para outro momento.

Revisão de segurança: veja `docs/RELATORIO_SEGURANCA.md`.

---

## 0. Antes de começar

1. Tenha em mãos o pacote do CRM com as pastas `app/` e `public_html/`.
2. Não envie para o servidor:
   - a pasta `ferramentas/` (só serve para testes locais e nunca vai para o servidor);
   - a pasta `docs/`;
   - os arquivos `README.md`, `ESTADO_DO_PROJETO.md` e `.gitignore`;
   - qualquer pasta `.git`.
3. Confira se o domínio mobihauss.com.br já está no seu plano da Hostinger.
4. Anote o seu usuário da hospedagem, que tem a forma `u123456789`. Ele aparece no caminho da pasta raiz.
   - Para achar esse caminho: **Websites** → **Manage site** → no menu lateral, **FTP Accounts**. O caminho aparece na parte "Create New FTP account".
   - Neste guia, esse usuário aparece como `USUARIO`.
   - Fonte: https://www.hostinger.com/support/1583494-what-is-the-path-to-your-website-s-root-home-directory-and-how-to-change-it-in-hostinger/

---

## 1. Criar o subdomínio e decidir onde fica a pasta `app/`

O CRM tem duas partes:

- `public_html/`: o que o navegador acessa (página de login, telas, webhook).
- `app/`: código, senhas, backups do banco, logs e arquivos dos clientes. **Nunca pode ficar dentro de uma pasta pública.**

A Hostinger avisa que tudo o que está em `public_html` fica acessível pela internet. Ela também orienta a não guardar ali arquivos com senhas nem backups. Fonte: https://docs.hostinger.com/websites/file-manager

### 1.1 Criar o subdomínio

1. Abra **Websites**.
2. Passe o mouse sobre o site do domínio principal e clique em **Manage site**.
3. No menu lateral, abra **Domains**.
4. Em **Your domains**, clique em **Add subdomain** e digite `crm`.
5. A tela mostra a pasta do subdomínio. Você pode manter a pasta padrão ou clicar em **Change** para escolher outra.
   - Pela documentação, a pasta padrão é "uma subpasta dentro da pasta principal do site, com o mesmo nome do subdomínio".
   - Antes de confirmar, anote qual pasta ficou.

Fonte: https://www.hostinger.com/support/1583405-how-to-create-and-delete-subdomains-in-hostinger/

### 1.2 Ver onde a pasta ficou

1. Abra o Gerenciador de arquivos: no painel do site, **Files** → **File Manager**.
2. Escolha **All hosting files** para ver tudo o que fica ao lado de `domains`.
   - Fonte: https://docs.hostinger.com/websites/file-manager
3. Localize a pasta do subdomínio `crm`.

Existem dois casos possíveis.

**Caso A.** A pasta do subdomínio é `domains/crm.mobihauss.com.br/public_html`.

- É o caso que o código e os comandos de cron deste guia já esperam.
- Coloque `app/` em `domains/crm.mobihauss.com.br/app`, ao lado do `public_html` do subdomínio.
- O arquivo `public_html/caminho_app.php` já aponta para lá e não precisa mudar:
  - `define('APP_BOOT', dirname(__DIR__) . '/app/bootstrap.php');`

**Caso B.** A pasta do subdomínio fica dentro do `public_html` do site principal, por exemplo `domains/mobihauss.com.br/public_html/crm`.

- Se você puser `app/` ao lado de `crm`, ela também fica dentro de uma pasta pública. **Não faça isso.**
- Faça assim:
  1. Crie uma pasta fora de qualquer `public_html`, por exemplo `domains/mobihauss.com.br/crm-app/`, e envie o conteúdo de `app/` para dentro dela.
  2. Edite `caminho_app.php` (dentro da pasta do subdomínio). Troque a linha do `APP_BOOT` pelo caminho completo do arquivo `bootstrap.php`, por exemplo:
     - `define('APP_BOOT', '/home/USUARIO/domains/mobihauss.com.br/crm-app/bootstrap.php');`
  3. Use esse mesmo caminho nos crons (parte 10), no lugar de `/home/USUARIO/domains/crm.mobihauss.com.br/app/`.
  4. **Conferir no painel:** se o site principal tiver um `.htaccess` próprio (de WordPress, por exemplo), as regras dele podem afetar a subpasta `crm`. Teste o login depois de instalar.
- Observação técnica: os crons calculam a pasta pública como `../public_html` a partir de `app/`. No Caso B, esse cálculo erra a pasta. Isso só afeta o número de versão dos arquivos de estilo, que os crons não usam. Nada quebra.

Qual caso vale para esta conta: **conferir no painel**. A documentação da Hostinger não mostra o caminho exato de um subdomínio.

---

## 2. Criar o banco e o usuário MySQL

1. **Websites** → **Manage site** → no menu lateral, **Databases**.
2. Clique em **Add database**.
3. Escolha **Create a new database** e clique em **Continue**.
4. Na janela "Create a MySQL database and user", preencha:
   - **MySQL database name**: por exemplo `crm`;
   - **MySQL username**: por exemplo `crm`;
   - **Password**: digite uma senha ou clique em **Generate password**.
5. Não marque "Import data from a file". A instalação na Hostinger é do zero: o instalador exige um banco vazio, recusa banco com tabelas (`public_html/install.php`) e cria tudo sozinho, rodando todas as migrations em ordem (parte 7). Não é preciso importar nem rodar SQL à mão.
6. Clique em **Create**.
7. Anote o nome completo do banco e do usuário.
   - A Hostinger acrescenta um prefixo, como `u123456789_`, que não pode ser tirado.
   - A senha fica só com você e é digitada só no instalador (parte 7).
8. Regras da Hostinger: cada banco tem um único usuário, e a senha precisa ter pelo menos 8 caracteres, com número, letra maiúscula e letra minúscula.

Fonte: https://www.hostinger.com/support/1583542-how-to-create-a-new-mysql-database-in-hostinger/

Pontos para **conferir no painel**:

- Host e porta do MySQL. O instalador já vem com `localhost` e `3306`. A Hostinger diz apenas que os dados de conexão "aparecem na página do banco".
- Versão do MySQL ou do MariaDB. Serve qualquer um dos dois: MySQL 8 ou mais novo, ou MariaDB 10.6 ou mais novo.
  - As migrations não usam comando exclusivo do MariaDB. A instalação do zero (001 a 013) foi testada em MySQL 8.0.46, MariaDB 10.6.28 e MariaDB 10.11.14, com o mesmo resultado nos três (evidência: `crm-etapa9/testes/migrations_mysql_mariadb/`).
  - O mínimo vem dos painéis do CRM, que usam a função `LEAD()` (MySQL 8 ou MariaDB 10.2 ou mais novo, registrado em `ESTADO_DO_PROJETO.md`). Não foi testado em MariaDB abaixo de 10.6.

---

## 3. Ativar o SSL e forçar HTTPS

1. Abra **Websites** e clique em **Dashboard** ao lado do subdomínio `crm.mobihauss.com.br`.
2. No menu lateral, abra **Security** → **SSL**.
3. Clique em **Install SSL**.
   - O status passa de "Installing" para "Active", normalmente em poucos minutos e em até 1 hora.
   - O SSL vitalício da Hostinger cobre domínios e subdomínios hospedados com ela.
4. Para forçar HTTPS pelo painel: na lista de SSL, abra **More actions** ao lado do subdomínio e clique em **Force HTTPS**.
5. O CRM também força HTTPS sozinho. O arquivo `public_html/.htaccess` redireciona todo acesso `http://` para `https://` com código 301. Por isso o passo 4 é uma proteção a mais, não uma obrigação.
6. O webhook da Meta exige um certificado válido. Certificado autoassinado não é aceito (veja a parte 9).

Fonte: https://docs.hostinger.com/websites/ssl

---

## 4. Versão do PHP (8.3) e extensões

### 4.1 Versão

1. **Websites** → **Manage site** → no menu lateral, **PHP Configuration**.
2. Escolha a versão **8.3** e clique em **Update**. A troca leva alguns minutos.
3. **Atenção:** pela Hostinger, essa troca vale para **todos os sites do plano**, menos os feitos no AI Builder. A conta tem outros sites.
   - Se algum outro site não puder ir para 8.3, troque a versão só na pasta do subdomínio, pelo `.htaccess` dela.
   - A Hostinger mostra o bloco abaixo como exemplo, a ser colocado **no começo** do `.htaccess`. O exemplo dela é para o PHP 8.2 (`application/x-lsphp82`):

     ```
     <FilesMatch ".(php4|php5|php3|php2|php|phtml)$">
     SetHandler application/x-lsphp82
     </FilesMatch>
     ```

   - O nome para o PHP 8.3, `application/x-lsphp83`, segue o mesmo padrão, mas não aparece na página: **conferir no painel**.
   - A Hostinger avisa que essa troca por pasta não leva junto as extensões nem as opções do PHP.
4. O CRM funciona com PHP 8.1 ou mais novo (o instalador confere) e foi testado em 8.3.

Fontes:

- https://www.hostinger.com/support/1575755-how-to-change-the-php-version-of-your-hostinger-hosting-plan/
- https://www.hostinger.com/support/4047803-how-to-change-the-php-version-for-subfolders-or-subdomains-in-hostinger/

### 4.2 Extensões que o código usa

Esta lista foi levantada no código. O instalador (`public_html/install.php`) confere as cinco primeiras e mostra "Falta" se alguma estiver desligada.

1. **pdo_mysql**: conexão com o banco (`app/src/Core/Db.php`).
2. **mbstring**: textos com acento (`mb_substr`, `mb_strtolower` e outras, em vários arquivos).
3. **curl**: chamadas às APIs da Meta (`app/src/Service/GraphApi.php` e `MetaGraph.php`).
4. **fileinfo**: confere o tipo real dos PDFs e das mídias (`new finfo`, em `Propostas.php` e `WhatsappMidia.php`).
5. **openssl**: envio de e-mail SMTP com SSL ou STARTTLS (`ssl://` e `stream_socket_enable_crypto`, em `Mailer.php`).
6. Usadas também, normalmente embutidas no PHP: json, ctype, hash (assinatura do webhook), session e filter. **Conferir no painel** se aparecem na lista de embutidas.
7. **zlib**: obrigatória para o backup.
   - `app/src/Service/Backup.php` grava e lê o banco em `.sql.gz` com `gzopen`.
   - O instalador **não** confere essa extensão. Confira à mão na aba de extensões.
8. **zip**: opcional.
   - Com ela, o backup das mídias sai em `.zip` (`ZipArchive`).
   - Sem ela, o backup grava `.tar.gz`, que também precisa da zlib.

Como ligar uma extensão:

1. **PHP Configuration** → aba **PHP extensions**.
2. As extensões embutidas aparecem no topo e não podem ser desligadas.
3. Marque as que faltam e clique em **Save**, no fim da página.

Fonte: https://www.hostinger.com/support/4667515-how-to-manage-php-extensions-and-options-in-hostinger/

### 4.3 Opções do PHP (limites)

1. **PHP Configuration** → aba **PHP options**.
2. A Hostinger diz que alguns limites já vêm no máximo do plano. Depois de mudar algo, clique em **Save**.
   - Fonte: https://www.hostinger.com/support/4667515-how-to-manage-php-extensions-and-options-in-hostinger/
3. Valores que o CRM precisa:
   - `upload_max_filesize` e `post_max_size`: pelo menos **12M**, para os PDFs de proposta de até 10 MB. Use **100M** se quiser enviar documentos grandes pelo WhatsApp do CRM. As telas mostram o limite real.
   - `max_execution_time`: pelo menos **300 s**. O botão "Sincronizar agora" (Campanhas) pede até 300 s (`set_time_limit(300)` em `CampanhasController.php`), e o lote da carga inicial pede 180 s.
4. Se a aba não tiver o campo, a Hostinger documenta outro caminho: linhas `php_value` no `.htaccess`. Valem para `upload_max_filesize`, `post_max_size`, `memory_limit`, `max_input_time` e `max_execution_time`.
   - Fonte: https://www.hostinger.com/support/4622356-how-to-edit-php-values-via-htaccess-at-hostinger/
5. O `memory_limit` tem um máximo fixo por plano. A Hostinger manda conferir o valor na página PHP Info do painel.
   - Fonte: https://www.hostinger.com/support/1583711-what-is-php-memory-limit-at-hostinger/
6. O LiteSpeed pode ter um tempo máximo de resposta próprio, que corta antes do PHP: **conferir no painel**. Se "Sincronizar agora" parar no meio, avise o time. O prazo do botão pode ser reduzido no código (`MetaSync::PRAZO_BOTAO`).

---

## 5. Enviar os arquivos

1. Abra o Gerenciador de arquivos: **Files** → **File Manager**.
2. Use o botão **Upload**, que aceita arquivos ou uma pasta inteira. Prefira enviar as pastas a enviar um `.zip`.
   - Fonte: https://docs.hostinger.com/websites/file-manager
3. Envie:
   - o **conteúdo** de `public_html/` para a pasta do subdomínio. Devem chegar `index.php`, `install.php`, `caminho_app.php`, `.htaccess`, `robots.txt`, `assets/` e `webhooks/`;
   - a pasta `app/` inteira para o lugar decidido na parte 1 (Caso A ou B).
4. Confira se o `.htaccess` foi junto. Ele começa com ponto e pode ficar escondido.
   - Sem esse arquivo, as rotas não funcionam e o bloqueio de arquivos sensíveis não vale.
5. Confira se as pastas `app/storage/`, `app/storage/logs/` e `app/storage/cache/` existem no servidor.
   - O instalador exige `storage` e `storage/logs`.
   - O webhook e a cota do WhatsApp gravam em `storage/cache`.
6. Se usou `.zip`, confira pasta por pasta depois de extrair e apague o `.zip` da pasta pública.

---

## 6. Permissões

O que a Hostinger recomenda:

1. **644** para arquivos: o dono lê e grava; os outros só leem.
2. **755** para pastas.
3. Como mudar: no Gerenciador de arquivos, clique com o botão direito no item → **Permissions** → digite o número → **Update**.

Fonte: https://www.hostinger.com/support/1583244-how-to-set-access-rights-for-files-and-folders-in-hostinger/

Como aplicar no CRM:

1. Todo o código (`public_html/` e `app/`, menos `storage`): pastas 755 e arquivos 644.
   - Nunca use 777.
   - O código não precisa de mais nada além disso.
2. A pasta `app/` precisa permitir gravação **durante a instalação**, porque o instalador cria o `app/config.php` ali. O instalador confere isso e mostra "Falta" se não puder gravar.
3. `app/storage/` e tudo dentro dela precisam permitir gravação **sempre**. É ali que ficam:
   - logs, sessões e cache;
   - mídias do WhatsApp (`storage/midia`) e PDFs das propostas (`storage/propostas`);
   - backups (`storage/backups`).
   - As subpastas que faltarem o próprio CRM cria, com permissão 750 ou 700.
4. `app/config.php`: o instalador já grava esse arquivo com permissão **600**, que deixa só o dono ler. Não aumente.
5. Se o instalador mostrar "Falta" em alguma pasta, ajuste a permissão dela e recarregue a página.
6. Se 755 não bastar para gravar, **conferir no painel** com o suporte da Hostinger. Não use 777.

---

## 7. Rodar o instalador e apagar o `install.php`

1. No navegador, abra `https://crm.mobihauss.com.br/install.php`.
2. Parte "1. Requisitos do servidor": tudo deve estar "OK".
   - Itens conferidos: PHP 8.1 ou mais novo, as 5 extensões e a gravação em `app/`, `app/storage/` e `app/storage/logs/`.
   - Se algo mostrar "Falta", corrija (partes 4 e 6) e recarregue.
3. Parte "2. Chave de instalação":
   - No Gerenciador de arquivos, abra `app/storage/instalacao.chave` e copie o código.
   - Cole o código em **Código da chave**.
4. Parte "3. Banco MySQL":
   - **Host** e **Porta**: confira os dados da parte 2;
   - **Nome do banco** e **Usuário do banco**: com o prefixo `u123456789_`;
   - **Senha do banco**: você digita aqui.
5. Parte "4. Sistema": **URL do sistema** = `https://crm.mobihauss.com.br`. O instalador só aceita endereço com `https://`.
6. Parte "5. Gestor (primeiro usuário)":
   - **Nome**, **E-mail** e **Senha**;
   - a senha precisa de pelo menos 8 caracteres, com maiúscula, minúscula e número.
7. Clique em **Instalar**. O instalador roda todas as migrations em ordem, da 001 à última, no banco vazio. Quando der certo, aparece "Instalação concluída" com a lista de migrations aplicadas (001 a 013 no código de hoje, 13 itens).
   - Vale igual para MySQL 8 e MariaDB 10.6 ou mais novo.
   - Não rode nenhuma migration à mão antes nem depois da instalação. O `app/cron/migrate.php` só é usado nas atualizações futuras (parte 13).
   - Ao terminar, o instalador já gravou `app/config.php` e `app/storage/instalado.lock`.
   - Ele também apagou a chave de instalação.
8. **Apague o arquivo `install.php`** da pasta do subdomínio pelo Gerenciador de arquivos.
   - Mesmo já bloqueado pelo `instalado.lock`, ele não deve ficar no servidor.
9. Se a instalação parar no meio:
   - a tela mostra o erro;
   - apague as tabelas criadas no banco pelo phpMyAdmin (o caminho até o phpMyAdmin: **conferir no painel**);
   - tente de novo.

---

## 8. Preencher o `app/config.php` (quem digita e onde)

O instalador cria o arquivo com os campos de senha **vazios**. Quem preenche é **você**, abrindo o arquivo no editor do Gerenciador de arquivos.

O modelo de referência, sem nenhum valor secreto, é `app/config.exemplo.php` (vai no Git). O `app/config.php` de verdade nunca vai para o Git.

Cuidados:

- Digite cada valor entre as aspas simples, sem espaço antes nem depois.
- Salve o arquivo.
- Nunca copie esse arquivo para chat, e-mail ou Git.

Campos:

1. **E-mail** (recuperação de senha e resumo diário):
   - `email.smtp_senha`: a senha da conta financeiro@mobihauss.com.br;
   - `smtp_usuario` e `remetente` já vêm com esse e-mail; `smtp_host` vem `smtp.hostinger.com`, porta `465`.
   - A Hostinger confirma `smtp.hostinger.com`, SSL, porta 465, e indica 587 com STARTTLS se a criptografia der erro. O CRM aceita as duas portas (`Mailer.php`).
   - Os dados ficam no painel em **Emails** → **Manage** ao lado do domínio → **Connect Apps & Devices**.
   - Fonte: https://www.hostinger.com/support/1575756-how-to-get-email-account-configuration-details-for-hostinger-email/
2. **WhatsApp Cloud API**:
   - `whatsapp.token`: o token permanente do usuário do sistema;
   - `whatsapp.app_secret`: a chave secreta do app da Meta. Ela assina o webhook; sem ela, o CRM recusa todo aviso da Meta.
   - Em que tela da Meta fica o app secret: **conferir no painel**.
3. **Meta Marketing API** (Campanhas e investimento):
   - `meta_ads.token`: token de usuário do sistema com a permissão `ads_read` na conta de anúncios.
4. **API de Conversões**:
   - `conversoes.dataset_id`: só números, vem do Gerenciador de Eventos;
   - `conversoes.token`: token de usuário do sistema com `whatsapp_business_management` e `whatsapp_business_manage_events`.
5. Não mexa em:
   - `graph_base`: deve continuar `https://graph.facebook.com` nos três blocos. Só muda em teste local;
   - `app.chave`, que é gerada pelo instalador;
   - `app.debug`, que deve ficar `false` no servidor.

Depois, confira dentro do CRM (entre como gestor):

1. **Configurações > WhatsApp**:
   - preencha **Phone number ID**, **WABA ID (conta do WhatsApp Business)** e **App ID** e clique em **Salvar WhatsApp**;
   - confira "Chave secreta do app (app/config.php): preenchida";
   - clique em **Testar conexão**.
2. **Configurações > Anúncios Meta**: clique em **Testar token**. Confira nome da conta, status, moeda BRL e fuso.
3. **Configurações > Conversões**: dataset e token aparecem só como "preenchido" ou "não preenchido". O CRM nunca mostra o valor.

---

## 9. Webhook do WhatsApp no Meta for Developers

O que o código usa:

- Endereço do webhook: `https://crm.mobihauss.com.br/webhooks/whatsapp.php`.
  - O arquivo é `public_html/webhooks/whatsapp.php`.
  - A tela **Configurações > WhatsApp** mostra esse endereço em "URL de retorno".
- Verify token: é gerado no próprio CRM, no botão **Gerar verify token**, em **Configurações > WhatsApp**, cartão "Webhook".
  - Se gerar outro depois, o antigo deixa de valer e precisa ser trocado também no painel da Meta.
- Campos que o código trata (`app/src/Service/WhatsappProcessador.php`, mesma lista da tela):
  - `messages`
  - `smb_message_echoes`
  - `history`
  - `smb_app_state_sync`
  - `account_update`

Passo a passo:

1. Confira primeiro:
   - SSL ativo (parte 3);
   - `whatsapp.app_secret` preenchido (parte 8);
   - verify token gerado no CRM.
2. No painel da Meta, abra **App Dashboard > WhatsApp > Configuration**.
   - Se o app foi criado com o caso de uso "Connect with customers through WhatsApp", o caminho é **App Dashboard > Use cases > Customize > Configuration**.
3. Em **Callback URL**, cole o endereço do webhook.
4. Em **Verify token**, cole o verify token que o CRM mostra.
5. Confirme.
   - A Meta envia uma verificação, e o CRM responde com o código de desafio quando o token bate. Isso está em `WhatsappWebhook::verificar`.
   - Se a Meta recusar, confira se o token foi copiado inteiro e se o SSL está "Active".
6. Depois da verificação, o painel mostra a lista de campos. Assine os 5 campos da lista acima.

Regras da Meta que o CRM já cumpre:

- O endpoint precisa de certificado TLS/SSL válido. Certificado autoassinado não é aceito.
- Todo aviso chega com a assinatura `X-Hub-Signature-256` (HMAC-SHA256 com o app secret). O CRM recusa com 403 o aviso sem assinatura certa.
- A resposta 200 deve ser rápida. O CRM grava, responde e processa depois. O que não for processado na hora, o cron das 5 em 5 minutos processa.
- Avisos podem ter até 3 MB. O CRM recusa os maiores com 413.
- Se o CRM não responder, a Meta tenta de novo várias vezes por até 7 dias. Por isso, uma queda curta do servidor não perde mensagem.

Fontes:

- https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint/
- https://developers.facebook.com/docs/whatsapp/cloud-api/guides/set-up-webhooks/

Pontos para **conferir no painel**:

- Se a conta do WhatsApp Business (WABA) também precisa estar inscrita no app para os avisos chegarem. As páginas abertas não tratam disso.
- A documentação da Meta descreve `smb_message_echoes`, `history` e `smb_app_state_sync` como campos de quem entrou na Cloud API "por um provedor de soluções". Confira se eles aparecem na lista do seu app. Esses campos servem para a Coexistência com o app WhatsApp Business.

---

## 10. Crons (tarefas agendadas)

Onde criar:

1. No painel do site, abra **Advanced** → **Cron Jobs**.
2. Em **Create a New Cron Job**, escolha o tipo **PHP**. A Hostinger já preenche `/usr/bin/php` e o seu caminho, e você completa o resto.
3. Preencha o horário em **Minute**, **Hour**, **Day**, **Month** e **Weekday**.
4. Clique em **Save**.
5. Na lista **List of Cron Jobs**:
   - **Run now** roda na hora;
   - **View Output** mostra a saída da última execução;
   - para mudar um cron, apague e crie de novo.

Fonte: https://docs.hostinger.com/websites/cron-jobs e https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/

**Um único cron.** Na Hostinger fica só o `run.php`, a cada 5 minutos. Quem decide o que roda e quando é o agendador em PHP do próprio CRM (`app/src/Service/Agendador.php`), sempre no fuso **America/Sao_Paulo** (horário de Brasília).

- A Hostinger informa que os crons seguem o horário UTC. Com o agendador, isso não importa: nenhum horário é convertido à mão e o fuso do servidor não muda nada.
- Cada rotina diária roda **uma vez por dia**, na primeira execução do cron a partir do horário. Se o cron estava parado no horário, a rotina roda assim que ele voltar, no mesmo dia. Se falhar, tenta de novo 1 h depois.
- Cada rotina grava a última execução. Tudo aparece em **Configurações > Saúde do sistema**, no quadro "Agenda das rotinas".

Cron a criar (troque `USUARIO` pelo usuário da conta; no Caso B da parte 1, troque também o caminho de `app/`):

1. **Cron principal, a cada 5 minutos (o único)**
   - Horário: `*/5 * * * *`
   - Comando: `/usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/run.php`
   - A cada execução (5 min):
     - fila do webhook do WhatsApp, mídias pendentes e mensagens presas em "enviando";
     - automações: follow-ups, propostas vencendo, oportunidades paradas, alerta de lead sem atendimento e e-mail aos gestores;
     - **API de Conversões**: envio da fila, com prazo de 60 s por execução;
     - painéis: tempos de resposta e limpeza do cache vencido.
   - Agenda decidida pelo agendador (horário de Brasília):
     - **3h: backup** do banco e dos arquivos (mídias e propostas), guardando 14 dias. Detalhes na parte 12;
     - **4h: limpeza diária**: `webhook_log` processado com mais de 30 dias, `mensagem_status` com mais de 90 dias, notificações lidas com mais de 90 dias e os logs `app-AAAA-MM-DD.log` e `emails.log` sem alteração há mais de 30 dias (o `php-erros.log` não é apagado);
     - **6h: insights da Meta** (recupera os dias perdidos), com releitura de ontem e hoje às 8h, 11h, 14h, 17h e 20h;
     - **a cada 6 h: estrutura da Meta** (campanhas, conjuntos e anúncios);
     - **7h30: resumo por e-mail** (horário configurável em Configurações > Automações), enviado uma vez por dia, entre o horário e 2 h depois.
   - O `run.php` só roda pela linha de comando (pela web responde 403) e tem trava contra duas execuções ao mesmo tempo. O backup tem trava própria e roda por último, então o WhatsApp nunca espera o backup.
2. **Migrations (não fica agendado)**: veja a parte 13.
3. **Backup na hora (não fica agendado)**: `/usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/backup.php` roda um backup fora do horário. Ele conta como o backup do dia.

**Teste do fuso real do cron (fazer na Fase 1 da migração e anotar o resultado).** Serve para registrar como o servidor se comporta; o CRM não depende disso.

1. Crie um cron temporário do tipo **Custom** com o comando:
   `date; date -u; /usr/bin/php -r 'echo date_default_timezone_get(), " ", PHP_VERSION, PHP_EOL;'`
2. Clique em **Run now** e abra **View Output**.
3. Anote no `ESTADO_DO_PROJETO.md`:
   - a hora local do servidor (`date`) e a hora UTC (`date -u`), com o horário de Brasília do momento do teste;
   - o fuso padrão e a versão do PHP da linha de comando.
4. Apague o cron temporário.
5. O tipo **Custom** roda qualquer comando, segundo a documentação da Hostinger (https://docs.hostinger.com/websites/cron-jobs). Se o painel recusar o comando: **conferir no painel**.
6. A documentação da Hostinger diz que os crons seguem o horário UTC+0 (https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/). Este teste confirma isso no servidor real.

Depois de criar:

1. Clique em **Run now** no cron principal.
2. Em **View Output**, o esperado é uma linha que começa com `OK em`.
3. Se aparecer erro de sintaxe, o `/usr/bin/php` da linha de comando pode ser uma versão antiga. Qual versão o `/usr/bin/php` usa: **conferir no painel**.
4. Confira no CRM:
   - **Configurações > Automações** mostra "Última execução do cron";
   - **Configurações > Saúde do sistema** mostra a última execução de cada cron.

---

## 11. Backups automáticos da Hostinger (manter ligados)

Os backups da Hostinger continuam valendo e somam com o backup do próprio CRM.

1. No painel do site, abra **Files** → **Backups**. A tela tem 3 abas: **Manage backups**, **Restore and download** e **Restore history**.
2. O cartão **Automated backups** mostra quando é o próximo. Pela Hostinger, o plano Business tem backup **diário**, e ele também permite backup manual.
3. Limites do backup manual: um a cada 24 horas, e nenhum nas 2 horas seguintes a qualquer backup.
4. **Antes de instalar e antes de cada atualização**, faça um backup manual ou baixe o backup do banco.
5. Para restaurar:
   - abra **Restore and download** e escolha **Files backup** ou **Database backup**;
   - escolha a data e confirme;
   - para o subdomínio, clique em **Change** ao lado do domínio.
6. Cuidado: restaurar **sobrescreve** os arquivos ou o banco atual e não pode ser desfeito. Baixe o estado atual antes.
7. O que a Hostinger não inclui no backup:
   - as caixas de e-mail;
   - a configuração do servidor;
   - arquivos de exportação de banco e de backups de plugin guardados nas pastas do site.
   - Por isso, os arquivos de `app/storage/backups/` podem ficar de fora do backup da Hostinger. Baixe uma cópia deles de tempos em tempos.
8. Quantos dias os backups ficam guardados: **conferir no painel**.

Fontes:

- https://docs.hostinger.com/websites/backups
- https://www.hostinger.com/support/10717644-new-web-and-cloud-hosting-limits-at-hostinger/

---

## 12. Backup e restauração do próprio CRM

### 12.1 O que o backup diário faz

O backup roda todo dia às 3h (horário de Brasília) pelo agendador do cron principal (parte 10). O código está em `app/src/Service/BackupExecucao.php` e `app/cron/backup.php` roda o mesmo backup à mão. Ele faz quatro coisas:

1. Copia o banco inteiro para `app/storage/backups/crm-banco-AAAA-MM-DD.sql.gz`, em PHP puro, sem `mysqldump`.
2. Copia as mídias do WhatsApp (`storage/midia`) e os PDFs das propostas (`storage/propostas`) para `crm-arquivos-AAAA-MM-DD.zip`.
   - Se o PHP não tiver a extensão zip, o arquivo sai como `.tar.gz`.
3. Guarda 14 dias. Os mais antigos são apagados só depois de um backup do banco bem-sucedido.
4. Registra o resultado em **Configurações > Saúde do sistema**.

Mais detalhes:

- Os arquivos são criados com permissão 600.
- Rodar de novo no mesmo dia substitui o arquivo do dia.
- Esse backup fica no mesmo servidor do CRM. Por isso, mantenha também o backup da Hostinger (parte 11) e baixe de vez em quando um backup pelo Gerenciador de arquivos.

### 12.2 Como restaurar o banco

A restauração usa `app/cron/restaurar.php` e só roda pela linha de comando. As instruções completas estão no topo desse arquivo.

1. Faça antes um backup do estado atual: rode o `backup.php` ou faça um backup manual da Hostinger.
2. Pare o cron `run.php` enquanto restaura (o backup e todas as rotinas rodam por ele).
   - A documentação da Hostinger só mostra **Delete** para tirar um cron. Então apague e crie de novo no fim.
   - Se existe uma opção de pausar: **conferir no painel**.
3. Confira o arquivo sem mudar nada:
   - `/usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/restaurar.php --arquivo=/home/USUARIO/domains/crm.mobihauss.com.br/app/storage/backups/crm-banco-AAAA-MM-DD.sql.gz --conferir`
4. Restaure: o mesmo comando, trocando `--conferir` por `--confirmo`.
   - Sem `--confirmo`, nada é restaurado.
   - Para restaurar num banco de teste em vez do banco do CRM, acrescente `--banco=NOME_DO_BANCO`.
5. Atenção:
   - restaurar **apaga e recria** cada tabela que está no backup;
   - o que foi gravado depois do backup se perde;
   - um arquivo cortado ou alterado é recusado antes de qualquer mudança.
6. Recrie o cron do `run.php`.
7. Precisa das mídias também? Extraia o `crm-arquivos-AAAA-MM-DD.zip` e copie as pastas `midia/` e `propostas/` para `app/storage/`.

### 12.3 Como rodar os comandos

Sem SSH:

1. Crie um cron do tipo PHP com o comando.
2. Clique em **Run now** e leia o resultado em **View Output**.
3. **Apague o cron em seguida.**

Com SSH:

- Os planos Premium Web ou maiores têm SSH.
- Para ligar: **Websites** → **Manage site** → **SSH Access** → **Enable**.
- Fonte: https://www.hostinger.com/support/1583645-how-to-enable-ssh-access-in-hostinger/

---

## 13. Como atualizar o CRM depois (novas versões)

1. Faça um backup:
   - backup manual da Hostinger (parte 11);
   - cópia datada dos arquivos que vão mudar, numa pasta fora da pública, por exemplo `domains/crm.mobihauss.com.br/backup-AAAA-MM-DD/`.
2. Envie primeiro os arquivos novos e os de `app/migrations/`. Depois o resto do código. Os arquivos de `public_html/assets/` vão por último.
3. Aplique as migrations novas (só as que ainda não rodaram; o sistema anota cada uma na tabela `migrations`):
   - comando: `/usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/migrate.php`;
   - sem SSH, crie um cron do tipo PHP com esse comando, use **Run now**, leia **View Output** ("Aplicadas: ..." ou "Nenhuma migration pendente.") e apague o cron.
4. Abra o CRM e confira as telas que mudaram.

---

## 14. Plano de volta atrás

**Na primeira publicação** (o CRM ainda não está em uso):

1. Se o instalador ou o login falhar:
   - apague as tabelas do banco pelo phpMyAdmin;
   - apague `app/config.php` e `app/storage/instalado.lock`;
   - envie de novo o `install.php` e repita a parte 7.
2. Se o webhook der problema:
   - no painel da Meta, deixe de assinar os campos ou tire a Callback URL;
   - o número continua funcionando no celular (Coexistência);
   - a Meta reenvia os avisos não aceitos por até 7 dias (parte 9).

**Numa atualização**:

1. Volte os arquivos da pasta `backup-AAAA-MM-DD/`, na ordem inversa do envio.
2. Migration que só **acrescenta** tabela ou coluna não precisa ser desfeita: o código antigo continua funcionando.
3. Se o banco ficou errado:
   - restaure pelo `restaurar.php` (parte 12), ou pela Hostinger em **Restore and download** → **Database backup** (parte 11);
   - as duas formas sobrescrevem o banco: escolha a data certa.
4. Confira a página de login, o Kanban, Conversas e **Configurações > Saúde do sistema**.
5. Anote o que aconteceu e o que foi restaurado.

---

## 15. Hospedagem compartilhada × VPS

**O que muda.** Pelos textos oficiais da Hostinger:

1. **Recursos**:
   - na compartilhada, os sites dividem o mesmo servidor (processador, memória e disco);
   - na VPS, cada um tem a sua parte reservada.
2. **Controle**:
   - a VPS dá acesso root e permite configurar o servidor;
   - na compartilhada, a Hostinger cuida do servidor (atualizações, correções de segurança e monitoramento);
   - na VPS, quem cuida é você, a não ser que contrate VPS gerenciada.
3. **Quando migrar**, segundo a Hostinger:
   - quando o site fica lento em horários de pico;
   - quando os limites de processador, memória ou disco são atingidos com frequência.

Fonte: https://www.hostinger.com/tutorials/shared-hosting-vs-vps-hosting/

**Limites do plano.**

1. Business, versões vendidas a partir de 17/12/2025:
   - 3 GB de memória, 2 núcleos, 50 GB e backup diário;
   - versões antigas têm 1,5 GB;
   - a versão do seu plano aparece em **Details** no painel;
   - fonte: https://www.hostinger.com/support/10717644-new-web-and-cloud-hosting-limits-at-hostinger/
2. Plano Unlimited, que a Hostinger diz ter substituído o Business com os mesmos limites:
   - 60 PHP workers e 600.000 inodes;
   - tempo máximo de execução do PHP: 360 s;
   - limite de memória do PHP: 2048 MB;
   - tempo máximo de consulta MySQL: 120 s;
   - fonte: https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/
   - Esses números valem para o seu plano Business? **Conferir no painel** (PHP Info e Resources Usage).
3. Os 3 GB são divididos com os outros sites da conta.
4. VPS KVM 1: 1 vCPU, 4 GB, 50 GB. VPS KVM 2: 2 vCPU, 8 GB, 100 GB. Mesma fonte do item 2.

**Cron.**

1. Na compartilhada, o cron é o do painel, em UTC.
   - O CRM foi feito para isso: um único cron de 5 em 5 minutos, com prazos curtos (60 s e 120 s) e o agendador em PHP decidindo os horários no fuso de Brasília.
2. Na VPS, o cron e o PHP são configurados por você.
3. Limite de quantidade ou de frequência de crons na compartilhada: **conferir no painel**. A documentação aberta não informa.

**Como saber se está no limite.**

1. Abra a página **Resources Usage** e veja os gráficos **CPU**, **Memory**, **Throughput (I/O)** e **PHP Workers**. O tracejado marca o limite, e **Faults** marca quando ele foi atingido.
2. No limite de memória ou de processos, aparece erro 503. No limite de PHP workers, aparecem demoras.
3. A Hostinger recomenda trocar de plano se processos ou memória baterem o limite de 10 a 20 vezes no mês.

Fonte: https://www.hostinger.com/support/1583532-what-to-do-if-your-hosting-plan-limits-are-reached-in-hostinger/

**Quando vale migrar o CRM para VPS** (recomendação baseada nos critérios oficiais acima):

1. **Resources Usage** mostra **Faults** de memória ou de processos várias vezes por mês, ou erro 503 no CRM.
2. O cron passa a demorar perto de 5 minutos todo dia, mesmo depois dos ajustes. Veja em **View Output** e em **Configurações > Saúde do sistema**.
3. A pasta de mídias (`app/storage/midia`) cresce perto do espaço do plano.
4. Os outros 5 sites da conta deixam o CRM lento em horário de pico.

Enquanto nada disso acontecer, a compartilhada atende. O CRM não usa WebSocket nem processo contínuo: as telas se atualizam por consulta periódica.

---

## 16. Checklist final antes de liberar para a equipe

1. [ ] `https://crm.mobihauss.com.br` abre com cadeado, e `http://` redireciona para `https://`.
2. [ ] `install.php` foi apagado do servidor.
3. [ ] `app/` está fora de qualquer `public_html` (parte 1).
4. [ ] Estes endereços **não** abrem (resposta 403 ou 404):
   - `https://crm.mobihauss.com.br/caminho_app.php`
   - `https://crm.mobihauss.com.br/.htaccess`
   - `https://crm.mobihauss.com.br/app/config.php`
5. [ ] `app/config.php` está com permissão 600 e `app.debug` como `false`.
6. [ ] O gestor entra com e-mail e senha, e "Esqueci minha senha" envia e-mail (o SMTP real funciona).
7. [ ] PHP 8.3 está ativo, e o instalador mostrou todas as extensões "OK".
8. [ ] Só o cron principal (`run.php`, a cada 5 min) está criado. **View Output** começa com `OK em`. O teste do fuso real do cron (parte 10) foi anotado.
9. [ ] **Configurações > Automações** mostra a última execução do cron com horário recente.
10. [ ] **Configurações > Saúde do sistema** sem alertas.
11. [ ] Existe pelo menos 1 arquivo em `app/storage/backups/` depois da primeira noite.
12. [ ] **Configurações > WhatsApp**: IDs salvos, "Chave secreta do app" preenchida, **Testar conexão** ok, fila sem erro.
13. [ ] Webhook verificado no painel da Meta, com os 5 campos assinados.
14. [ ] **Configurações > Anúncios Meta**: **Testar token** ok (moeda BRL, fuso da conta).
15. [ ] **Configurações > Conversões**: dataset e token "preenchido".
16. [ ] Backup automático da Hostinger ativo, e um backup manual feito depois da instalação.
17. [ ] Horário comercial, funis, etapas e listas conferidos em **Configurações**.
18. [ ] A pasta `ferramentas/` **não** está no servidor.
19. [ ] A conferência no ar foi feita pelo time de testes (skill 08) e aprovada pelo squad (09).

---

## Links oficiais consultados (abertos em 08/12/2026)

Hostinger:

- https://www.hostinger.com/support/1583542-how-to-create-a-new-mysql-database-in-hostinger/
- https://www.hostinger.com/support/1583405-how-to-create-and-delete-subdomains-in-hostinger/
- https://www.hostinger.com/support/1583494-what-is-the-path-to-your-website-s-root-home-directory-and-how-to-change-it-in-hostinger/
- https://docs.hostinger.com/websites/file-manager
- https://docs.hostinger.com/websites/ssl
- https://www.hostinger.com/support/1575755-how-to-change-the-php-version-of-your-hostinger-hosting-plan/
- https://www.hostinger.com/support/4047803-how-to-change-the-php-version-for-subfolders-or-subdomains-in-hostinger/
- https://www.hostinger.com/support/4667515-how-to-manage-php-extensions-and-options-in-hostinger/
- https://www.hostinger.com/support/4622356-how-to-edit-php-values-via-htaccess-at-hostinger/
- https://www.hostinger.com/support/1583711-what-is-php-memory-limit-at-hostinger/
- https://www.hostinger.com/support/1583244-how-to-set-access-rights-for-files-and-folders-in-hostinger/
- https://docs.hostinger.com/websites/cron-jobs
- https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/
- https://docs.hostinger.com/websites/backups
- https://www.hostinger.com/support/10717644-new-web-and-cloud-hosting-limits-at-hostinger/
- https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/
- https://www.hostinger.com/support/1583532-what-to-do-if-your-hosting-plan-limits-are-reached-in-hostinger/
- https://www.hostinger.com/support/1583645-how-to-enable-ssh-access-in-hostinger/
- https://www.hostinger.com/support/1575756-how-to-get-email-account-configuration-details-for-hostinger-email/
- https://www.hostinger.com/tutorials/shared-hosting-vs-vps-hosting/

Meta for Developers:

- https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint/
- https://developers.facebook.com/docs/whatsapp/cloud-api/guides/set-up-webhooks/

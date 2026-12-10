# Ligar o formulário da Meta (Lead Ads) no CRM

Hoje está tudo pronto e **desligado**:
- o endereço `https://crm.mobihauss.com.br/webhooks/leadads.php` responde "Not Found" (404) e não grava nada;
- nenhuma chamada é feita para a Meta.

Quando ligado, cada lead do formulário instantâneo vira um lead no CRM com a origem **Meta Ads (Formulário)**, a campanha, o conjunto e o anúncio, e vai para o vendedor padrão. O CRM **não envia mensagem** ao cliente; o vendedor recebe uma notificação interna.

Regra que vale para todos os passos: tokens e chaves você digita direto no arquivo `app/config.php`. Nunca no chat, por e-mail ou no Git.

> Os nomes de menus da Meta mudam com frequência. Onde está escrito **conferir no painel**, o caminho exato não foi confirmado nesta versão; procure pelo nome do item.

## 1. O que você precisa ter antes

1. O mesmo app da Meta já usado pelo WhatsApp (a chave secreta do app já está no `config.php`, em `whatsapp` → `app_secret`).
2. Ser administradora da Página do Facebook que roda os anúncios de formulário.
3. Um token que consiga **ler os leads** da Página. A Meta exige a permissão `leads_retrieval` e acesso à Página (normalmente também `pages_show_list`, `pages_read_engagement` e `pages_manage_metadata`; **conferir no painel**). Pode ser:
   - o token do usuário do sistema que já está em `meta_ads` → `token`, **se** ele tiver essas permissões e acesso à Página; ou
   - um token de Página próprio, que vai em `leadads` → `token`.
4. Em **Configurações do negócio > Integrações > Acesso a leads** (Leads Access Manager; **conferir no painel**), confirme que o app/usuário do sistema do CRM tem acesso aos leads da Página. Sem isso a Meta recusa a leitura mesmo com a permissão certa.

## 2. Preencher o config.php da produção

1. No hPanel, abra o Gerenciador de arquivos e o `app/config.php` (mesmo caminho do passo a passo da Meta).
2. Confira se existe o bloco `leadads` (veja o modelo em `app/config.exemplo.php`). Se não existir, copie o bloco do modelo para antes do `];` final.
3. Preencha:
   - `'verify_token'` → invente um texto aleatório, só letras e números, com uns 30 caracteres. Você vai colar o mesmo texto na Meta.
   - `'token'` → deixe vazio para usar o de `meta_ads`, ou cole o token de Página.
   - `'app_secret'` → deixe vazio (usa o do WhatsApp, que é o mesmo app).
   - **Ainda não** mude `'ativo'`.
4. Salve.

## 3. Ligar e cadastrar o webhook na Meta

1. No `config.php`, troque `'ativo' => false` por `'ativo' => true` e salve. A partir daqui o endereço responde à verificação da Meta.
2. No painel de desenvolvedores da Meta, abra o app > **Webhooks** (**conferir no painel**; em apps com "casos de uso", pode estar em Use cases > Customize).
3. Escolha o objeto **Page** (Página), clique em assinar e preencha:
   - **Callback URL**: `https://crm.mobihauss.com.br/webhooks/leadads.php`
   - **Verify token**: o mesmo texto do `verify_token`.
4. Confirme. O CRM responde com o desafio (200). Se der erro, confira se `ativo` está `true` e se o texto é igual nos dois lugares.
5. Assine o campo **`leadgen`**.
6. A Página também precisa estar inscrita no app para mandar o `leadgen`. Isso é feito pela Graph API (`POST /{id-da-página}/subscribed_apps` com `subscribed_fields=leadgen`, usando um token da Página) ou pela ferramenta da Meta que faz essa inscrição (**conferir no painel**). Esse passo eu posso preparar com você quando for ligar.

## 4. Primeiro teste

1. Use a **Ferramenta de teste de anúncios de cadastro** da Meta (Lead Ads Testing Tool, em developers.facebook.com/tools/lead-ads-testing; **conferir no painel**): escolha a Página e o formulário e crie um lead de teste com um nome começando por "TESTE" e um celular seu.
2. Em até 5 minutos o lead aparece no CRM (Kanban e Leads), com a origem "Meta Ads (Formulário)".
3. Se não aparecer:
   - Sem token: o CRM guarda só o número do lead (status "sem_token") e cria quando o token for preenchido.
   - Token sem permissão ou sem acesso aos leads: o CRM tenta 5 vezes e avisa os gestores no sino.
   - O formulário precisa ter o campo de **telefone**: lead sem telefone brasileiro válido não entra (o CRM trabalha pelo WhatsApp).
   - Se nada disso explicar, me avise: a tabela `leadads_leads` do banco guarda a situação e o erro de cada lead recebido.

## 5. Desligar

Troque `'ativo'` para `false` no `config.php`. O endereço volta a responder 404 e nada é gravado. Os leads que já entraram continuam no CRM.

## Como o CRM trata os dados

- O aviso da Meta só é aceito com a assinatura `X-Hub-Signature-256` certa (chave secreta do app); sem ela, 403.
- Cada lead é gravado uma vez só (o mesmo `leadgen_id` repetido não duplica).
- WhatsApp já cadastrado com lead aberto: não cria outro; entra uma anotação no lead existente e o vendedor é avisado.
- Campos extras do formulário (ex.: "qual ambiente") vão para a anotação do lead.
- Nenhum token aparece na tela, no log ou no Git.

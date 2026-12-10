<?php
// Modelo de configuração. O instalador cria o app/config.php real com estes campos.
// Nunca coloque senhas reais neste arquivo de exemplo nem no Git.
return [
    'app' => [
        'url' => 'https://crm.mobihauss.com.br',
        'debug' => false,              // true só em teste local: mostra erros na tela
        'chave' => 'XXXX',             // gerada pelo instalador (64 caracteres aleatórios)
        'cdn' => 'https://cdn.jsdelivr.net/npm',
    ],
    'db' => [
        'host' => 'localhost',
        'porta' => 3306,
        'nome' => 'XXXX',
        'usuario' => 'XXXX',
        'senha' => 'XXXX',
    ],
    'email' => [
        'modo' => 'smtp',              // smtp | mail | log (log = só grava em storage/logs/emails.log, para teste)
        'smtp_host' => 'smtp.hostinger.com',
        'smtp_porta' => 465,           // 465 (SSL) ou 587 (STARTTLS)
        'smtp_usuario' => 'financeiro@mobihauss.com.br', // conta de e-mail da Hostinger
        'smtp_senha' => 'XXXX',
        'remetente' => 'financeiro@mobihauss.com.br',
        'remetente_nome' => 'CRM Mobi Hauss',
    ],
    // WhatsApp Cloud API (Etapa 4). Token de acesso permanente (usuário do sistema) e chave secreta do app:
    // a usuária digita direto aqui, pelo Gerenciador de arquivos. Nunca no Git nem no chat.
    'whatsapp' => [
        'token' => '',
        'app_secret' => '',
        'graph_base' => 'https://graph.facebook.com', // só muda em teste (servidor falso local)
    ],
    // Meta Marketing API (Etapa 5, só leitura): token de usuário do sistema com a permissão ads_read na conta de anúncios.
    // Pode ser o mesmo usuário do sistema do WhatsApp, desde que tenha ads_read. A usuária digita aqui; nunca no Git nem no chat.
    'meta_ads' => [
        'token' => '',
        'graph_base' => 'https://graph.facebook.com', // só muda em teste (simulador local)
    ],
    // API de Conversões (Etapa 6, Business Messaging do WhatsApp): ID do dataset (Gerenciador de Eventos) e token de
    // usuário do sistema com whatsapp_business_management e whatsapp_business_manage_events. A usuária digita aqui;
    // nunca no Git, no chat, na tela ou no log.
    'conversoes' => [
        'dataset_id' => '',
        'token' => '',
        'graph_base' => 'https://graph.facebook.com', // só muda em teste (simulador local)
    ],
    // Lote 3 (3.4): Lead Ads da Meta (formulário instantâneo). DESLIGADO até a usuária seguir
    // docs/passo-a-passo-lead-ads.md. Desligado, /webhooks/leadads.php responde 404 e não grava nada.
    // verify_token: texto aleatório que a usuária inventa e cola também no painel da Meta. app_secret vazio = usa o do
    // whatsapp; token vazio = usa o de meta_ads (precisa da permissão leads_retrieval na página). Nunca no Git nem no chat.
    'leadads' => [
        'ativo' => false,
        'verify_token' => '',
        'app_secret' => '',
        'token' => '',
        'graph_base' => '', // vazio = https://graph.facebook.com; só muda em teste (simulador local)
    ],
];

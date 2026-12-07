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
];

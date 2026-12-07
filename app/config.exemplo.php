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
        'smtp_usuario' => 'XXXX',      // e-mail completo da conta criada no hPanel
        'smtp_senha' => 'XXXX',
        'remetente' => 'XXXX',         // normalmente o mesmo e-mail do smtp_usuario
        'remetente_nome' => 'CRM Mobi Hauss',
    ],
];

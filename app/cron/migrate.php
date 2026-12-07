<?php
// Aplica migrations pendentes. Uso (SSH ou cron do hPanel):
//   php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/migrate.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}
define('PUBLIC_DIR', dirname(__DIR__, 2) . '/public_html');
require dirname(__DIR__) . '/bootstrap.php';

if (!Config::instalado()) {
    fwrite(STDERR, "CRM não instalado: rode o instalador primeiro.\n");
    exit(1);
}
$aplicadas = (new Migrador(Db::pdo()))->aplicarPendentes();
if ($aplicadas) {
    Log::info('Migrations aplicadas pelo cron', ['arquivos' => $aplicadas]);
    echo 'Aplicadas: ' . implode(', ', $aplicadas) . PHP_EOL;
} else {
    echo 'Nenhuma migration pendente.' . PHP_EOL;
}

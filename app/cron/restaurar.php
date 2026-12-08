<?php
// RESTAURAR UM BACKUP DO BANCO (Etapa 8). Só pela linha de comando (SSH do hPanel ou terminal).
//
// ATENÇÃO: restaurar APAGA e recria cada tabela que está no backup. Tudo o que foi gravado depois do backup se perde.
//
// Passo a passo (produção):
//   1. Faça antes um backup do estado atual: php .../app/cron/backup.php (ou um backup manual da Hostinger).
//   2. No hPanel > Avançado > Cron Jobs, desative o run.php e o backup.php enquanto restaura.
//   3. Veja os backups disponíveis:  ls -l /home/USUARIO/domains/crm.mobihauss.com.br/app/storage/backups/
//   4. Confira o arquivo sem mudar nada (só lê e valida):
//        /usr/bin/php .../app/cron/restaurar.php --arquivo=.../app/storage/backups/crm-banco-AAAA-MM-DD.sql.gz --conferir
//   5. Restaure (no banco do app/config.php):
//        /usr/bin/php .../app/cron/restaurar.php --arquivo=.../app/storage/backups/crm-banco-AAAA-MM-DD.sql.gz --confirmo
//      Para restaurar em OUTRO banco (ex.: um banco de teste criado no hPanel, com o mesmo usuário do MySQL):
//        ... --arquivo=... --banco=NOME_DO_BANCO --confirmo
//   6. Reative os crons. Se precisar das mídias/propostas, extraia crm-arquivos-AAAA-MM-DD.zip e copie as pastas
//      midia/ e propostas/ para app/storage/.
//
// Como funciona: lê o .sql.gz em streaming (nunca o arquivo inteiro na memória). Primeiro confere o arquivo inteiro
// (cabeçalho, comandos permitidos, rodapé e integridade do gzip); só então executa. Um arquivo cortado ou alterado
// é recusado antes de qualquer mudança no banco. Tabelas que existem no banco e não estão no backup não são tocadas.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}
define('PUBLIC_DIR', dirname(__DIR__, 2) . '/public_html');
require dirname(__DIR__) . '/bootstrap.php';

if (!Config::instalado()) {
    fwrite(STDERR, "CRM não instalado.\n");
    exit(1);
}

$opc = getopt('', ['arquivo:', 'banco:', 'confirmo', 'conferir']);
$arquivo = is_string($opc['arquivo'] ?? null) ? $opc['arquivo'] : '';
$conferir = isset($opc['conferir']);
$confirmo = isset($opc['confirmo']);
$bancoConfig = (string) Config::get('db.nome', '');
$banco = is_string($opc['banco'] ?? null) ? $opc['banco'] : $bancoConfig;

$uso = "Uso:\n  php restaurar.php --arquivo=CAMINHO/crm-banco-AAAA-MM-DD.sql.gz --conferir\n"
    . "  php restaurar.php --arquivo=CAMINHO/crm-banco-AAAA-MM-DD.sql.gz [--banco=NOME] --confirmo\n";
if ($arquivo === '' || (!$conferir && !$confirmo)) {
    fwrite(STDERR, $uso);
    exit(2);
}
if (!preg_match('/\.sql\.gz$/', $arquivo) || !is_file($arquivo) || !is_readable($arquivo)) {
    fwrite(STDERR, "Arquivo não encontrado ou não é .sql.gz.\n");
    exit(2);
}
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $banco)) {
    fwrite(STDERR, "Nome de banco inválido (use letras, números e _).\n");
    exit(2);
}
@set_time_limit(0);

// 1. Conferência completa (só leitura)
$t0 = microtime(true);
$n = 0;
$tabelas = [];
try {
    foreach (Backup::comandos($arquivo) as $cmd) {
        $n++;
        if (preg_match('/^CREATE TABLE `((?:[^`]|``)+)`/', $cmd, $m)) {
            $tabelas[] = str_replace('``', '`', $m[1]);
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Arquivo recusado: ' . $e->getMessage() . "\n");
    exit(1);
}
echo 'Arquivo conferido: ' . $n . ' comandos, ' . count($tabelas) . ' tabelas (' . round(microtime(true) - $t0, 1) . " s).\n";
if (!$confirmo) {
    echo "Nada foi alterado (modo --conferir). Para restaurar, use --confirmo.\n";
    exit(0);
}

// 2. Restauração. No banco do sistema, segura as travas do cron e do backup para nada gravar no meio.
$noBancoDoSistema = $banco === $bancoConfig;
$travas = [];
if ($noBancoDoSistema) {
    foreach (['cron.lock', 'backup.lock'] as $arq) {
        $fp = fopen(STORAGE_DIR . '/' . $arq, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            fwrite(STDERR, "O cron ou o backup está rodando agora. Desative os crons no hPanel, espere terminar e tente de novo.\n");
            exit(1);
        }
        $travas[] = $fp;
    }
    if ((int) Db::valor("SELECT GET_LOCK('crm_cron_run', 0)") !== 1 || (int) Db::valor("SELECT GET_LOCK('crm_backup', 0)") !== 1) {
        fwrite(STDERR, "O cron ou o backup está rodando agora (banco). Tente de novo em instantes.\n");
        exit(1);
    }
}
echo 'Restaurando no banco ' . $banco . ($noBancoDoSistema ? ' (o banco do sistema)' : '') . "...\n";

try {
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', (string) Config::get('db.host', 'localhost'), (int) Config::get('db.porta', 3306), $banco);
    $pdo = new PDO($dsn, (string) Config::get('db.usuario', ''), (string) Config::get('db.senha', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => true,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        PDO::ATTR_TIMEOUT => 10,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "Não foi possível conectar ao banco $banco com o usuário do app/config.php.\n");
    exit(1);
}

$feitos = 0;
$t1 = microtime(true);
$tabelaAtual = '';
try {
    $pdo->exec("SET NAMES utf8mb4");
    foreach (Backup::comandos($arquivo) as $cmd) {
        if (preg_match('/^CREATE TABLE `((?:[^`]|``)+)`/', $cmd, $m)) {
            $tabelaAtual = str_replace('``', '`', $m[1]);
            echo '  ' . $tabelaAtual . "\n";
        }
        $pdo->exec($cmd);
        $feitos++;
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
} catch (Throwable $e) {
    $msg = $e instanceof PDOException ? ('erro do MySQL ' . ($e->errorInfo[1] ?? '?')) : $e->getMessage();
    Log::erro('Restauração interrompida', ['banco' => $banco, 'tabela' => $tabelaAtual, 'comando' => $feitos + 1, 'erro' => $msg]);
    fwrite(STDERR, "Restauração INTERROMPIDA no comando " . ($feitos + 1) . " (tabela $tabelaAtual): $msg.\n"
        . "O banco ficou parcialmente restaurado: corrija e rode de novo (cada tabela é recriada do zero).\n");
    exit(1);
} finally {
    if ($noBancoDoSistema) {
        Db::valor("SELECT RELEASE_LOCK('crm_cron_run')");
        Db::valor("SELECT RELEASE_LOCK('crm_backup')");
        foreach ($travas as $fp) {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}

// Tabelas do banco que não estavam no backup (ex.: criadas por migration posterior): ficam como estavam
$extras = array_diff($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), $tabelas);
Log::info('Backup restaurado', ['banco' => $banco, 'comandos' => $feitos, 'tabelas' => count($tabelas), 'segundos' => round(microtime(true) - $t1, 1)]);
echo 'Restauração concluída: ' . $feitos . ' comandos, ' . count($tabelas) . ' tabelas em ' . round(microtime(true) - $t1, 1) . " s.\n";
if ($extras) {
    echo 'Tabelas que não estavam no backup e não foram tocadas: ' . implode(', ', $extras) . "\n";
}
if ($noBancoDoSistema) {
    echo "Rode php app/cron/migrate.php (aplica migrations mais novas que o backup) e reative os crons no hPanel.\n";
}
exit(0);

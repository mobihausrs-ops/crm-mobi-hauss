<?php
// Backup (Etapa 8). NÃO precisa de cron próprio: o app/cron/run.php (único cron, a cada 5 min) roda o backup
// às 3h de America/Sao_Paulo pelo Agendador, uma vez por dia, qualquer que seja o fuso do servidor.
// Este arquivo serve para rodar um backup na hora, à mão (SSH ou "Run now"):
//   /usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/backup.php
// O que faz:
//   1. Banco inteiro em app/storage/backups/crm-banco-AAAA-MM-DD.sql.gz (PHP puro via PDO, sem mysqldump).
//   2. Mídia do WhatsApp (app/storage/midia) e PDFs das propostas (app/storage/propostas) em
//      app/storage/backups/crm-arquivos-AAAA-MM-DD.zip (ou .tar.gz se o PHP não tiver a extensão zip).
//   3. Mantém 14 dias: apaga só os arquivos dessa pasta com esse padrão de nome, depois de um backup do banco bem-sucedido.
//   4. Grava em configuracoes: backup_ultima_execucao, backup_ultimo_ok_em e backup_resultado (tamanhos e contagens,
//      sem dado pessoal), mostrados em Configurações > Saúde do sistema.
// A data do nome é a do fuso da loja; rodar de novo no mesmo dia substitui o arquivo do dia (troca atômica).
// Saída: 0 = backup feito; 1 = falha; 2 = outro backup em andamento (nada feito).
// Restaurar: app/cron/restaurar.php (instruções no topo dele).
// Estes backups ficam no mesmo servidor: mantenha também os backups automáticos da Hostinger.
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


$res = BackupExecucao::executar();
if ($res === null) {
    // Código 2 (e não 0): quem rodou à mão ou por script sabe que este backup não foi feito
    fwrite(STDERR, "Outro backup está em andamento. Nenhum backup novo foi feito; tente de novo depois.\n");
    exit(2);
}

if ($res['ok']) {
    Log::info('Backup concluído', ['banco_bytes' => $res['banco']['bytes'], 'tabelas' => $res['banco']['tabelas'], 'linhas' => $res['banco']['linhas'],
        'arquivos_bytes' => $res['arquivos']['bytes'], 'arquivos' => $res['arquivos']['quantidade'], 'apagados' => $res['apagados'], 'segundos' => $res['segundos']]);
    echo 'OK em ' . $res['segundos'] . 's: banco=' . $res['banco']['arquivo'] . ' (' . $res['banco']['bytes'] . ' bytes, ' . $res['banco']['tabelas'] . ' tabelas, '
        . $res['banco']['linhas'] . ' linhas), arquivos=' . $res['arquivos']['arquivo'] . ' (' . $res['arquivos']['bytes'] . ' bytes, ' . $res['arquivos']['quantidade']
        . ' arquivos), apagados=' . $res['apagados'] . ', backups na pasta=' . $res['total_arquivos'] . PHP_EOL;
    exit(0);
}
fwrite(STDERR, 'Backup com falha: ' . $res['erro'] . PHP_EOL);
exit(1);

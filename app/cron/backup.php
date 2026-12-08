<?php
// Backup diário (Etapa 8). Agendar no hPanel > Avançado > Cron Jobs, uma vez por dia às 3h de Brasília.
// O cron da Hostinger usa UTC, então 3h de Brasília (UTC-3) = 6h UTC:
//   0 6 * * * /usr/bin/php /home/USUARIO/domains/crm.mobihauss.com.br/app/cron/backup.php
// O que faz:
//   1. Banco inteiro em app/storage/backups/crm-banco-AAAA-MM-DD.sql.gz (PHP puro via PDO, sem mysqldump).
//   2. Mídia do WhatsApp (app/storage/midia) e PDFs das propostas (app/storage/propostas) em
//      app/storage/backups/crm-arquivos-AAAA-MM-DD.zip (ou .tar.gz se o PHP não tiver a extensão zip).
//   3. Mantém 14 dias: apaga só os arquivos dessa pasta com esse padrão de nome, depois de um backup do banco bem-sucedido.
//   4. Grava em configuracoes: backup_ultima_execucao, backup_ultimo_ok_em e backup_resultado (tamanhos e contagens,
//      sem dado pessoal), mostrados em Configurações > Saúde do sistema.
// A data do nome é a do fuso da loja; rodar de novo no mesmo dia substitui o arquivo do dia (troca atômica).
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

// Limites da hospedagem compartilhada: no máximo 1 h; memória baixa (tudo em streaming, lotes de até 1 MB).
@set_time_limit(3600);
if (function_exists('proc_nice')) {
    @proc_nice(10);
}
umask(0077); // arquivos 0600 e pastas 0700: só o usuário do PHP lê

$arquivoTrava = STORAGE_DIR . '/backup.lock';
$fp = fopen($arquivoTrava, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    echo "Outro backup está em andamento.\n";
    exit(0);
}
if ((int) Db::valor("SELECT GET_LOCK('crm_backup', 0)") !== 1) {
    echo "Outro backup está em andamento (banco).\n";
    exit(0);
}

$inicio = microtime(true);
$inicioUtc = agora_utc();
$res = ['ok' => false, 'em' => $inicioUtc, 'segundos' => 0, 'banco' => null, 'arquivos' => null, 'apagados' => 0, 'erro' => null];
$codigo = 0;
try {
    $pasta = Backup::prepararPasta();
    $dia = Backup::dataHoje();

    // 1. Banco: grava num temporário e só troca pelo definitivo depois de conferir o arquivo inteiro.
    $nomeBanco = 'crm-banco-' . $dia . '.sql.gz';
    $tmp = $pasta . '/.' . $nomeBanco . '.parcial';
    try {
        $info = Backup::gerarBanco(Backup::conexaoLeitura(), $tmp);
        $conferidos = 0;
        foreach (Backup::comandos($tmp) as $_) {
            $conferidos++;
        }
        if (!@rename($tmp, $pasta . '/' . $nomeBanco)) {
            throw new RuntimeException('Não foi possível mover o backup do banco para o nome final.');
        }
        @chmod($pasta . '/' . $nomeBanco, 0600);
        $res['banco'] = ['arquivo' => $nomeBanco, 'bytes' => (int) filesize($pasta . '/' . $nomeBanco),
            'tabelas' => $info['tabelas'], 'linhas' => $info['linhas'], 'comandos' => $conferidos];
        if ($info['ignoradas']) {
            Log::aviso('Backup: views ignoradas (só tabelas entram no backup)', ['quantas' => count($info['ignoradas'])]);
        }
    } catch (Throwable $e) {
        @unlink($tmp);
        Log::erro('Backup do banco falhou', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
        $res['erro'] = 'Falha no backup do banco. Detalhes no log do servidor (app/storage/logs) de hoje.';
    }

    // 2. Arquivos (mídia e propostas): independente do banco; uma falha aqui não apaga o backup do banco.
    $parcial = null;
    try {
        $p = Backup::gerarPacote($pasta, $dia);
        $parcial = $p['parcial'];
        $ext = $p['formato'];
        $nomeArq = 'crm-arquivos-' . $dia . '.' . $ext;
        if (!@rename($parcial, $pasta . '/' . $nomeArq)) {
            throw new RuntimeException('Não foi possível mover o pacote de arquivos para o nome final.');
        }
        @chmod($pasta . '/' . $nomeArq, 0600);
        // Se o formato mudou no mesmo dia (zip <-> tar.gz), não deixa dois pacotes do dia
        $outro = $pasta . '/crm-arquivos-' . $dia . '.' . ($ext === 'zip' ? 'tar.gz' : 'zip');
        if (is_file($outro) && !is_link($outro)) {
            @unlink($outro);
        }
        $res['arquivos'] = ['arquivo' => $nomeArq, 'bytes' => (int) filesize($pasta . '/' . $nomeArq), 'formato' => $ext,
            'quantidade' => $p['arquivos'], 'bytes_origem' => $p['bytes_origem']];
    } catch (Throwable $e) {
        foreach (['zip', 'tar.gz'] as $x) {
            @unlink($pasta . '/.crm-arquivos-' . $dia . '.' . $x . '.parcial');
        }
        Log::erro('Backup dos arquivos falhou', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
        $res['erro'] = trim(($res['erro'] ?? '') . ' Falha no backup dos arquivos (mídia/propostas). Detalhes no log do servidor de hoje.');
    }

    // 3. Rotação só depois de um backup do banco bem-sucedido (nunca fica sem backup por causa da limpeza).
    if ($res['banco'] !== null) {
        $res['apagados'] = Backup::rotacionar();
    }
    $res['ok'] = $res['banco'] !== null && $res['arquivos'] !== null;
} catch (Throwable $e) {
    Log::erro('Falha no backup', ['tipo' => get_class($e), 'msg' => $e->getMessage(), 'arquivo' => basename($e->getFile()) . ':' . $e->getLine()]);
    $res['erro'] = 'Falha no backup. Detalhes no log do servidor de hoje.';
} finally {
    $total = 0;
    $qtd = 0;
    foreach (Backup::lista() as $b) {
        $total += $b['bytes'];
        $qtd++;
    }
    $res['total_bytes'] = $total;
    $res['total_arquivos'] = $qtd;
    $res['segundos'] = round(microtime(true) - $inicio, 1);
    try {
        ConfiguracaoRepository::set('backup_ultima_execucao', agora_utc());
        ConfiguracaoRepository::set('backup_resultado', json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if ($res['ok']) {
            ConfiguracaoRepository::set('backup_ultimo_ok_em', agora_utc());
        }
    } catch (Throwable $e) {
        Log::erro('Backup: não foi possível gravar o resultado', ['tipo' => get_class($e), 'msg' => $e->getMessage()]);
    }
    Db::valor("SELECT RELEASE_LOCK('crm_backup')");
    flock($fp, LOCK_UN);
    fclose($fp);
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

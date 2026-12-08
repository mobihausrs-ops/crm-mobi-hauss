<?php
// Etapa 8: execução do backup diário (banco + mídia/propostas, 14 dias). Chamada pelo agendador do app/cron/run.php
// às 3h de America/Sao_Paulo (Agendador) e também à mão por app/cron/backup.php. Detalhes do formato em Backup.php.
declare(strict_types=1);

final class BackupExecucao
{
    /**
     * Roda o backup completo com trava própria (flock storage/backup.lock + GET_LOCK 'crm_backup').
     * Devolve null quando outro backup já está em andamento; senão o resultado gravado em backup_resultado.
     * Com sucesso, marca a tarefa 'backup' do dia no Agendador (não roda de novo no mesmo dia).
     */
    public static function executar(): ?array
    {
        // Limites da hospedagem compartilhada: no máximo 1 h; memória baixa (tudo em streaming, lotes de até 1 MB).
        @set_time_limit(3600);
        if (function_exists('proc_nice')) {
            @proc_nice(10);
        }
        $umaskAntes = umask(0077); // arquivos 0600 e pastas 0700: só o usuário do PHP lê

        $arquivoTrava = STORAGE_DIR . '/backup.lock';
        $fp = fopen($arquivoTrava, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            if ($fp) {
                fclose($fp);
            }
            umask($umaskAntes);
            return null;
        }
        if ((int) Db::valor("SELECT GET_LOCK('crm_backup', 0)") !== 1) {
            flock($fp, LOCK_UN);
            fclose($fp);
            umask($umaskAntes);
            return null;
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
            umask($umaskAntes);
        }
        if ($res['ok']) {
            Agendador::marcar('backup');
        }
        return $res;
    }
}

<?php
// Lote 1 (v1.1.0): atualização do banco pelo cron, para publicar versões sem acesso ao terminal da hospedagem.
// Quando há migration nova na pasta app/migrations, o cron primeiro faz o backup completo (banco e arquivos, o mesmo
// do backup das 3h) e só aplica as migrations se o backup deu certo. As migrations do projeto só acrescentam
// (tabelas, colunas, índices), então o código anterior continua funcionando com o banco novo (volta atrás só do código).
// Falha (backup ou migration): registra, avisa os gestores e só tenta de novo depois de 6 h, sem travar o resto do
// cron. Na nova tentativa do mesmo dia não refaz o backup, para não gravar por cima do backup feito antes da 1ª.
declare(strict_types=1);

final class AtualizacaoBanco
{
    private const ESPERA_FALHA_S = 6 * 3600;

    public static function executar(): array
    {
        $migrador = new Migrador(Db::pdo());
        $pendentes = $migrador->pendentes();
        if (!$pendentes) {
            return [];
        }
        $falhou = (string) ConfiguracaoRepository::get('atualizacao_banco_falhou_em', '');
        if ($falhou !== '' && strtotime($falhou . ' UTC') > time() - self::ESPERA_FALHA_S) {
            return ['migrations_em_espera' => count($pendentes)];
        }
        $dia = Backup::dataHoje();
        if (ConfiguracaoRepository::get('atualizacao_banco_backup_dia') !== $dia) {
            $bk = BackupExecucao::executar();
            if ($bk === null) {
                Log::aviso('Migrations pendentes: backup em andamento, tenta de novo no próximo cron', ['pendentes' => $pendentes]);
                return ['migrations_aguardando' => count($pendentes)];
            }
            if (!$bk['ok']) {
                self::falha('Migrations NÃO aplicadas: o backup anterior falhou', ['pendentes' => $pendentes, 'erro' => $bk['erro']]);
                return ['migrations_sem_backup' => count($pendentes)];
            }
            ConfiguracaoRepository::set('atualizacao_banco_backup_dia', $dia);
            Log::info('Backup antes das migrations concluído', ['banco' => $bk['banco']['arquivo'] ?? null, 'arquivos' => $bk['arquivos']['arquivo'] ?? null]);
        }
        try {
            $aplicadas = $migrador->aplicarPendentes();
        } catch (Throwable $e) {
            self::falha('Erro ao aplicar migrations', ['pendentes' => $pendentes, 'tipo' => get_class($e), 'msg' => $e->getMessage()]);
            return ['migrations_erro' => 1];
        }
        ConfiguracaoRepository::set('atualizacao_banco_falhou_em', '');
        Log::info('Migrations aplicadas pelo cron', ['aplicadas' => $aplicadas]);
        Auditoria::registrar('migrations_aplicadas', 'migrations', null, ['aplicadas' => $aplicadas], null);
        return ['migrations_aplicadas' => count($aplicadas)];
    }

    /** Há migration ainda não aplicada? (telas novas avisam em vez de dar erro durante a publicação) */
    public static function pendente(): bool
    {
        try {
            return (new Migrador(Db::pdo()))->pendentes() !== [];
        } catch (Throwable) {
            return true;
        }
    }

    private static function falha(string $msg, array $ctx): void
    {
        Log::erro($msg, $ctx);
        ConfiguracaoRepository::set('atualizacao_banco_falhou_em', agora_utc());
        foreach (Automacoes::gestores() as $g) {
            NotificacaoRepository::criar((int) $g['id'], 'sistema', 'Atualização do banco não concluída. Veja Configurações > Saúde do sistema e o log do servidor.', '/configuracoes?aba=saude', 'atualizacao_banco:' . gmdate('YmdH'));
        }
    }
}

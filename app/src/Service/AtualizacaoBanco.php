<?php
// Lote 1 (v1.1.0): atualização do banco pelo cron, para publicar versões sem acesso ao terminal da hospedagem.
// Quando há migration nova na pasta app/migrations, o cron primeiro faz o backup completo (banco e arquivos, o mesmo
// do backup das 3h) e só aplica as migrations se o backup deu certo. Sem backup, não mexe no banco e tenta de novo
// no próximo cron. As migrations do projeto só acrescentam (tabelas, colunas, índices), então o código anterior
// continua funcionando com o banco novo (volta atrás só do código).
declare(strict_types=1);

final class AtualizacaoBanco
{
    public static function executar(): array
    {
        $migrador = new Migrador(Db::pdo());
        $pendentes = $migrador->pendentes();
        if (!$pendentes) {
            return [];
        }
        $bk = BackupExecucao::executar();
        if ($bk === null) {
            Log::aviso('Migrations pendentes: backup em andamento, tenta de novo no próximo cron', ['pendentes' => $pendentes]);
            return ['migrations_aguardando' => count($pendentes)];
        }
        if (!$bk['ok']) {
            Log::erro('Migrations NÃO aplicadas: o backup anterior falhou', ['pendentes' => $pendentes, 'erro' => $bk['erro']]);
            return ['migrations_sem_backup' => count($pendentes)];
        }
        $aplicadas = $migrador->aplicarPendentes();
        Log::info('Migrations aplicadas pelo cron', ['aplicadas' => $aplicadas, 'backup_banco' => $bk['banco']['arquivo'] ?? null, 'backup_arquivos' => $bk['arquivos']['arquivo'] ?? null]);
        Auditoria::registrar('migrations_aplicadas', 'migrations', null, ['aplicadas' => $aplicadas], null);
        return ['migrations_aplicadas' => count($aplicadas)];
    }
}

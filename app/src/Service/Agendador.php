<?php
// Etapa 8: agendador em PHP. A Hostinger tem UM único cron (app/cron/run.php a cada 5 min); é este agendador que
// decide o que roda e quando, sempre no fuso America/Sao_Paulo (fixo, não depende do fuso do servidor nem do cron).
// Agenda:
//   - backup diário do banco e dos arquivos: às 3h (BackupExecucao);
//   - limpeza diária (webhook_log, notificações lidas, logs, mensagem_status): às 4h (Manutencao);
//   - insights da Meta: às 6h, e releituras às 8h, 11h, 14h, 17h e 20h (MetaSync, usando Agendador::agora());
//   - estrutura da Meta: a cada 6 h (MetaSync);
//   - resumo por e-mail: às 7h30, horário configurável em Configurações > Automações (Automacoes::resumoDiario).
// Tarefa diária: roda na primeira execução do cron a partir do horário, uma vez por dia (chave agenda_<tarefa>_dia).
// Se o cron estava parado no horário, roda assim que voltar, no mesmo dia. Falha: nova tentativa em 1 h.
// Cada tarefa grava a última execução (agenda_<tarefa>_em, em UTC) e o dia local em que rodou.
declare(strict_types=1);

final class Agendador
{
    public const FUSO = 'America/Sao_Paulo';
    public const HORA_BACKUP = '03:00';
    public const HORA_LIMPEZA = '04:00';
    public const ESPERA_NOVA_TENTATIVA = 3600; // segundos

    /** Tarefas mostradas em Configurações > Saúde do sistema: chave => [nome, quando]. */
    public const TAREFAS = [
        'backup' => ['Backup do banco e dos arquivos', 'todo dia às 3h'],
        'limpeza' => ['Limpeza diária', 'todo dia às 4h'],
        'meta_insights' => ['Insights da Meta', 'todo dia às 6h (releituras às 8h, 11h, 14h, 17h e 20h)'],
        'meta_estrutura' => ['Estrutura da Meta', 'a cada 6 h'],
        'resumo' => ['Resumo por e-mail', 'todo dia no horário de Configurações > Automações (padrão 7h30)'],
    ];

    public static function fuso(): DateTimeZone
    {
        static $f = null;
        return $f ??= new DateTimeZone(self::FUSO);
    }

    /** Agora em America/Sao_Paulo. $agora (timestamp) só para testes. */
    public static function agora(?int $agora = null): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . ($agora ?? time())))->setTimezone(self::fuso());
    }

    /** Dia de hoje (AAAA-MM-DD) em America/Sao_Paulo. */
    public static function hoje(?int $agora = null): string
    {
        return self::agora($agora)->format('Y-m-d');
    }

    /**
     * true quando a tarefa diária deve rodar agora: já passou do horário (HH:MM, America/Sao_Paulo), ainda não
     * rodou com sucesso hoje e a última tentativa tem mais de 1 h. Grava a tentativa (o próximo cron não repete).
     */
    public static function devida(string $tarefa, string $hora, ?int $agora = null): bool
    {
        $local = self::agora($agora);
        if ($local->format('H:i') < $hora || ConfiguracaoRepository::get('agenda_' . $tarefa . '_dia') === $local->format('Y-m-d')) {
            return false;
        }
        $tentativa = ConfiguracaoRepository::get('agenda_' . $tarefa . '_tentativa_em');
        $ts = $agora ?? time();
        if ($tentativa && $ts - (int) strtotime($tentativa . ' UTC') < self::ESPERA_NOVA_TENTATIVA) {
            return false;
        }
        ConfiguracaoRepository::set('agenda_' . $tarefa . '_tentativa_em', gmdate('Y-m-d H:i:s', $ts));
        return true;
    }

    /** Marca a tarefa como executada com sucesso hoje (dia local) e grava a hora (UTC). */
    public static function marcar(string $tarefa, ?int $agora = null): void
    {
        ConfiguracaoRepository::set('agenda_' . $tarefa . '_dia', self::hoje($agora));
        ConfiguracaoRepository::set('agenda_' . $tarefa . '_em', gmdate('Y-m-d H:i:s', $agora ?? time()));
    }

    /** Situação de cada tarefa para a tela: nome, quando, última execução (UTC) e dia local. */
    public static function situacao(): array
    {
        $r = [];
        foreach (self::TAREFAS as $k => [$nome, $quando]) {
            $r[$k] = ['nome' => $nome, 'quando' => $quando,
                'ultima' => ConfiguracaoRepository::get('agenda_' . $k . '_em'),
                'dia' => ConfiguracaoRepository::get('agenda_' . $k . '_dia'),
                'tentativa' => ConfiguracaoRepository::get('agenda_' . $k . '_tentativa_em')];
        }
        return $r;
    }
}

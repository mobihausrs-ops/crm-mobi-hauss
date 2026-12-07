<?php
// Números do cabeçalho, da página Início e do polling de alertas (sempre no escopo do usuário logado).
declare(strict_types=1);

final class Alertas
{
    private static ?array $cache = null;

    public static function semAtendimento(): array
    {
        return Automacoes::listarSemAtendimento(Acesso::escopoLeads('o'));
    }

    public static function paradas(): array
    {
        return Automacoes::listarParadas(Acesso::escopoLeads('o'));
    }

    /** Resumo para o cabeçalho e o Início. Com $lista = true inclui os leads sem atendimento. */
    public static function resumo(bool $lista = false): array
    {
        if (self::$cache === null) {
            $t = TarefaRepository::contadores();
            $sem = self::semAtendimento();
            self::$cache = [
                'tarefas_hoje' => $t['hoje'] + $t['atrasadas'],
                'hoje' => $t['hoje'],
                'atrasadas' => $t['atrasadas'],
                'semana' => $t['semana'],
                'sem_atendimento' => count($sem),
                'paradas' => count(self::paradas()),
                'minutos' => Automacoes::minutosAlerta(),
                // Momento do alerta mais recente: o som toca quando ele avança (lead novo passou dos 10 min)
                'ultimo_alerta_em' => $sem ? max(array_column($sem, 'alerta_em')) : null,
                'notificacoes' => NotificacaoRepository::naoLidas((int) Auth::id()),
                'lista' => array_map(static fn($l) => [
                    'id' => (int) $l['id'], 'nome' => (string) $l['nome'], 'desde' => data_br($l['inicio']),
                    'link' => url('/oportunidades/' . (int) $l['id']),
                ], array_slice($sem, 0, 20)),
            ];
        }
        $r = self::$cache;
        if (!$lista) {
            unset($r['lista']);
        }
        return $r;
    }
}

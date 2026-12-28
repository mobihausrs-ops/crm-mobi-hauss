<?php
// Relatórios (28/12/2026): o período dos relatórios é sempre um mês do calendário, no fuso da loja.
// - Mês atual: do dia 1 até hoje, comparado com o mês anterior do dia 1 ao mesmo dia (mesma regra do "Mês atual").
// - Mês fechado: do dia 1 ao último dia, comparado com o mês anterior inteiro.
// O filtro devolvido tem o mesmo formato do PainelFiltro, para reaproveitar os cálculos já testados dos painéis
// (PainelTrafego e PainelAtendimento). Vendas sempre pela data da venda (coorte "venda"), como a meta do mês.
declare(strict_types=1);

final class RelatorioMes
{
    public const MESES = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    public const MESES_ATRAS = 24;

    /** Filtro do mês pedido ('AAAA-MM'); mês inválido, futuro ou antigo demais vira o mês atual. */
    public static function filtro(mixed $mes, ?string $hoje = null): array
    {
        $hoje ??= Periodo::hojeLocal();
        $atual = substr($hoje, 0, 7);
        $mes = is_string($mes) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) ? $mes : $atual;
        if ($mes > $atual || !in_array($mes, array_column(self::opcoes($hoje), 'valor'), true)) {
            $mes = $atual;
        }
        $de = $mes . '-01';
        $emAndamento = $mes === $atual;
        $ate = $emAndamento ? $hoje : (new DateTimeImmutable($de))->format('Y-m-t');
        [$antDe, $antAte] = PainelFiltro::anterior($emAndamento ? 'mes' : 'mes_anterior', $de, $ate);
        return [
            'periodo' => 'personalizado',
            'de' => $de, 'ate' => $ate,
            'ant_de' => $antDe, 'ant_ate' => $antAte,
            'funil' => null, 'linha' => null, 'origem' => null, 'campanha' => null,
            'coorte' => 'venda',
            'aviso' => null,
            'mes' => $mes,
            'mes_anterior' => substr($antDe, 0, 7),
            'em_andamento' => $emAndamento,
            'rotulo' => self::nome($mes),
            'rotulo_anterior' => self::nome(substr($antDe, 0, 7)),
            'dias_mes' => (int) (new DateTimeImmutable($de))->format('t'),
            'dias_passados' => (int) (new DateTimeImmutable($ate))->format('j'),
        ];
    }

    /** "Dezembro de 2026". */
    public static function nome(string $mes): string
    {
        [$a, $m] = array_map('intval', explode('-', $mes));
        return ucfirst(self::MESES[$m]) . ' de ' . $a;
    }

    /** Meses do seletor, do atual para trás. */
    public static function opcoes(?string $hoje = null): array
    {
        $hoje ??= Periodo::hojeLocal();
        $d = new DateTimeImmutable(substr($hoje, 0, 7) . '-01');
        $r = [];
        for ($i = 0; $i < self::MESES_ATRAS; $i++) {
            $m = $d->modify("-$i month")->format('Y-m');
            $r[] = ['valor' => $m, 'rotulo' => self::nome($m)];
        }
        return $r;
    }

    /** Chave do cache dos relatórios (o período entra inteiro, para o mês em andamento mudar a cada dia). */
    public static function chave(array $f): array
    {
        return ['mes' => $f['mes'], 'de' => $f['de'], 'ate' => $f['ate']];
    }
}

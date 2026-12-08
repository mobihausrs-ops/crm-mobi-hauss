<?php
// Filtros dos painéis (Etapa 7): período com comparação ao período anterior, funil, linha, origem, campanha e coorte.
// Tudo validado aqui; as consultas só recebem valores já conferidos.
declare(strict_types=1);

final class PainelFiltro
{
    public const PERIODOS = [
        'hoje' => 'Hoje', '7' => 'Últimos 7 dias', '30' => 'Últimos 30 dias', '90' => 'Últimos 90 dias',
        'mes' => 'Mês atual', 'mes_anterior' => 'Mês anterior', 'personalizado' => 'Personalizado',
    ];
    public const COORTES = ['lead' => 'Por data do lead', 'venda' => 'Por data da venda'];
    public const MAX_DIAS = 400;

    /** Lê e valida os filtros da URL. */
    public static function daRequisicao(array $get, ?string $hoje = null): array
    {
        $hoje ??= Periodo::hojeLocal();
        $txt = static fn(string $k): string => is_string($get[$k] ?? null) ? trim($get[$k]) : '';
        $periodo = isset(self::PERIODOS[$txt('periodo')]) ? $txt('periodo') : '30';
        $aviso = null;
        $h = new DateTimeImmutable($hoje);
        switch ($periodo) {
            case 'hoje':
                $de = $ate = $hoje;
                break;
            case '7':
            case '30':
            case '90':
                $ate = $hoje;
                $de = $h->modify('-' . ((int) $periodo - 1) . ' day')->format('Y-m-d');
                break;
            case 'mes':
                $de = $h->format('Y-m-01');
                $ate = $hoje;
                break;
            case 'mes_anterior':
                $de = $h->modify('first day of last month')->format('Y-m-d');
                $ate = $h->modify('last day of last month')->format('Y-m-d');
                break;
            default: // personalizado
                $de = $txt('de');
                $ate = $txt('ate');
                if (!Periodo::dataValida($ate)) {
                    $ate = $hoje;
                }
                if (!Periodo::dataValida($de)) {
                    $de = (new DateTimeImmutable($ate))->modify('-29 day')->format('Y-m-d');
                }
                if ($de > $ate) {
                    [$de, $ate] = [$ate, $de];
                }
                $dias = self::dias($de, $ate);
                if ($dias > self::MAX_DIAS) {
                    $de = (new DateTimeImmutable($ate))->modify('-' . (self::MAX_DIAS - 1) . ' day')->format('Y-m-d');
                    $aviso = 'Período limitado a ' . self::MAX_DIAS . ' dias.';
                }
        }
        [$antDe, $antAte] = self::anterior($periodo, $de, $ate);
        $id = static function (string $k) use ($txt): ?int {
            $v = $txt($k);
            return preg_match('/^[1-9]\d{0,9}$/', $v) ? (int) $v : null;
        };
        $campanha = $txt('campanha');
        return [
            'periodo' => $periodo,
            'de' => $de, 'ate' => $ate,
            'ant_de' => $antDe, 'ant_ate' => $antAte,
            'funil' => $id('funil'),
            'linha' => $id('linha'),
            'origem' => $id('origem'),
            'campanha' => preg_match('/^\d{1,32}$/', $campanha) ? $campanha : null,
            'coorte' => isset(self::COORTES[$txt('coorte')]) ? $txt('coorte') : 'lead',
            'aviso' => $aviso,
        ];
    }

    /**
     * Período anterior de mesmo tamanho: hoje → ontem; 7/30/90/personalizado → os N dias imediatamente antes;
     * mês atual (1 até hoje) → mês anterior do dia 1 ao mesmo dia; mês anterior → o mês antes dele, inteiro.
     */
    public static function anterior(string $periodo, string $de, string $ate): array
    {
        $d = new DateTimeImmutable($de);
        if ($periodo === 'mes') {
            $ini = $d->modify('first day of last month');
            $ultimo = (int) $ini->format('t');
            $dia = min((int) (new DateTimeImmutable($ate))->format('j'), $ultimo);
            return [$ini->format('Y-m-d'), $ini->format('Y-m-') . sprintf('%02d', $dia)];
        }
        if ($periodo === 'mes_anterior') {
            $ini = $d->modify('first day of last month');
            return [$ini->format('Y-m-d'), $ini->format('Y-m-t')];
        }
        $n = self::dias($de, $ate);
        return [$d->modify("-$n day")->format('Y-m-d'), $d->modify('-1 day')->format('Y-m-d')];
    }

    public static function dias(string $de, string $ate): int
    {
        return (int) (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->days + 1;
    }

    /** Parâmetros que entram na URL (links, CSV) e na chave do cache. */
    public static function consulta(array $f): array
    {
        $q = ['periodo' => $f['periodo']];
        if ($f['periodo'] === 'personalizado') {
            $q['de'] = $f['de'];
            $q['ate'] = $f['ate'];
        }
        foreach (['funil', 'linha', 'origem', 'campanha'] as $k) {
            if ($f[$k] !== null) {
                $q[$k] = (string) $f[$k];
            }
        }
        $q['coorte'] = $f['coorte'];
        return $q;
    }

    /**
     * Condição comum das oportunidades (alias o): sem excluídas, sem leads de teste, escopo do perfil e filtros.
     * @return array{0:string,1:array}
     */
    public static function where(array $f, bool $comCampanha = true): array
    {
        [$esc, $p] = Acesso::escopoLeads('o');
        $w = ['o.excluido_em IS NULL', 'o.is_teste = 0', $esc];
        if ($f['funil'] !== null) {
            $w[] = 'o.funil_id = ?';
            $p[] = $f['funil'];
        }
        if ($f['linha'] !== null) {
            $w[] = 'o.linha_principal_id = ?';
            $p[] = $f['linha'];
        }
        if ($f['origem'] !== null) {
            $w[] = 'o.origem_id = ?';
            $p[] = $f['origem'];
        }
        if ($comCampanha && $f['campanha'] !== null) {
            $w[] = 'o.campanha_id = ?';
            $p[] = $f['campanha'];
        }
        return [implode(' AND ', $w), $p];
    }

    /** Diferença do fuso da loja para UTC em minutos (America/Sao_Paulo = -180), para agrupar por dia/hora local. */
    public static function minutosFuso(string $data): int
    {
        return intdiv((new DateTimeImmutable($data . ' 12:00:00', fuso_exibicao()))->getOffset(), 60);
    }

    /** Texto do período para a tela: "01/11/2026 a 30/11/2026" ou "08/12/2026". */
    public static function rotulo(string $de, string $ate): string
    {
        $br = static fn(string $d): string => (new DateTimeImmutable($d))->format('d/m/Y');
        return $de === $ate ? $br($de) : $br($de) . ' a ' . $br($ate);
    }
}

<?php
// Formatação brasileira dos números dos painéis (tela e CSV). Valor ausente ou divisão por zero = "—".
declare(strict_types=1);

final class PainelFormato
{
    public static function valor(mixed $v, string $fmt): string
    {
        if ($v === null) {
            return '—';
        }
        $v = (float) $v;
        return match ($fmt) {
            'moeda' => str_replace('R$ ', "R$\u{00A0}", moeda($v)), // sem quebra entre R$ e o número
            'pct' => self::num($v, 1) . '%',
            'roas' => self::num($v, 2) . 'x', // na tela "2,35x"; no CSV o número puro (csv())
            'min' => self::minutos($v),
            'dias' => self::num($v, 1) . ($v >= 0.95 && $v < 1.05 ? ' dia' : ' dias'),
            'msgs' => self::num($v, 0) . ((int) round($v) === 1 ? ' mensagem' : ' mensagens'),
            'nps' => self::num($v, 1), // Etapa 9: média das notas de 0 a 10
            default => self::num($v, 0),
        };
    }

    /** "1 venda", "2 vendas", "0 vendas" (número no formato brasileiro). */
    public static function plural(int|float $n, string $singular, string $plural): string
    {
        return self::num($n, 0) . ' ' . ((int) round($n) === 1 ? $singular : $plural);
    }

    public static function num(float|int|null $v, int $casas = 0): string
    {
        return $v === null ? '—' : number_format((float) $v, $casas, ',', '.');
    }

    /** 12 min · 1 h 05 min · 2 d 3 h (minutos de expediente). */
    public static function minutos(float $m): string
    {
        $m = (int) round($m);
        if ($m < 60) {
            return $m . ' min';
        }
        if ($m < 1440) {
            return intdiv($m, 60) . ' h ' . sprintf('%02d', $m % 60) . ' min';
        }
        return intdiv($m, 1440) . ' d ' . intdiv($m % 1440, 60) . ' h';
    }

    /**
     * Comparação com o período anterior: ['texto', 'classe', 'icone', 'leitura'] ou null quando não dá para comparar.
     * Percentuais comparam em pontos percentuais (p.p.); o resto em % de variação.
     */
    public static function delta(array $c): ?array
    {
        $a = $c['valor'];
        $b = $c['anterior'];
        if ($a === null || $b === null) {
            return null;
        }
        $a = (float) $a;
        $b = (float) $b;
        if ($c['formato'] === 'pct') {
            $d = $a - $b;
            $texto = self::num(abs($d), 1) . ' p.p.';
        } elseif ($b == 0.0) {
            $d = $a;
            $texto = $a == 0.0 ? '0%' : 'antes era 0';
        } else {
            $d = ($a - $b) / abs($b) * 100;
            $texto = self::num(abs($d), 1) . '%';
        }
        if (abs($d) < 0.05) {
            return ['texto' => 'igual', 'classe' => 'delta-neutro', 'icone' => 'bi-dash', 'leitura' => 'Sem variação'];
        }
        $sobe = $d > 0;
        $bom = $sobe === (bool) $c['sobe_bom'];
        $leitura = $c['formato'] !== 'pct' && $b == 0.0 ? 'Aumento: antes era 0' : ($sobe ? 'Aumento' : 'Queda') . ' de ' . $texto;
        return [
            'texto' => $texto,
            'classe' => $bom ? 'delta-bom' : 'delta-ruim',
            'icone' => $sobe ? 'bi-arrow-up-right' : 'bi-arrow-down-right',
            'leitura' => $leitura . ($bom ? ' (melhor)' : ' (pior)'),
        ];
    }

    /** Número para CSV (sem "R$", vírgula decimal, sem separador de milhar). Vazio quando não há valor. */
    public static function csv(mixed $v, int $casas = 2): string
    {
        return $v === null ? '' : number_format((float) $v, $casas, ',', '');
    }
}

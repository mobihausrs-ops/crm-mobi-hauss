<?php
// Lote 3 (v1.3.0): contas de dinheiro em CENTAVOS inteiros (sem float), para o financeiro e as comissões.
// O banco guarda DECIMAL(12,2); aqui o texto "1234.56" vira 123456 e volta sem arredondamento de ponto flutuante.
declare(strict_types=1);

final class Dinheiro
{
    /** Teto de um valor (R$ 99.999.999,99), dentro do DECIMAL(12,2). */
    public const MAXIMO = 9_999_999_999;

    /** DECIMAL do banco ("1234.56", "-10.5", null) → centavos. */
    public static function doBanco(string|int|float|null $v): int
    {
        if ($v === null || $v === '') {
            return 0;
        }
        $s = is_float($v) ? number_format($v, 2, '.', '') : trim((string) $v);
        if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,}))?$/', $s, $m)) {
            return 0;
        }
        $dec = substr(str_pad($m[3] ?? '', 2, '0'), 0, 2);
        $c = (int) $m[2] * 100 + (int) $dec;
        return $m[1] === '-' ? -$c : $c;
    }

    /**
     * Valor digitado pela pessoa ("1.234,56", "1234,5", "1234.56", "R$ 300") → centavos, ou null se inválido.
     * Ponto seguido de 3 dígitos é separador de milhar; vírgula é decimal.
     */
    public static function doTexto(string $t): ?int
    {
        $t = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $t));
        if ($t === '') {
            return null;
        }
        if (str_contains($t, ',')) {
            $t = str_replace('.', '', $t);
            $t = str_replace(',', '.', $t);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $t)) {
            $t = str_replace('.', '', $t);
        }
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $t, $m)) {
            return null;
        }
        $c = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        return $c <= self::MAXIMO ? $c : null;
    }

    /** Centavos → texto para o banco ("1234.56"). */
    public static function paraBanco(int $c): string
    {
        $neg = $c < 0;
        $c = abs($c);
        return ($neg ? '-' : '') . intdiv($c, 100) . '.' . str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Centavos → "R$ 1.234,56". */
    public static function br(int $c): string
    {
        $neg = $c < 0;
        $c = abs($c);
        return ($neg ? '- ' : '') . 'R$ ' . number_format(intdiv($c, 100), 0, ',', '.') . ',' . str_pad((string) ($c % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Percentual ("5.5", "5,50") → centésimos de ponto (550), ou null se fora de 0 a 100. */
    public static function percentualDoTexto(string $t): ?int
    {
        $t = str_replace(',', '.', trim(str_replace('%', '', $t)));
        if ($t === '') {
            return 0;
        }
        if (!preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $t, $m)) {
            return null;
        }
        $p = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        return $p <= 10000 ? $p : null;
    }

    /** Valor × percentual (centésimos de ponto), arredondado ao centavo (meio centavo sobe; negativo espelha). */
    public static function aplicarPercentual(int $centavos, int $pctCentesimos): int
    {
        $neg = $centavos < 0;
        $r = intdiv(abs($centavos) * $pctCentesimos + 5000, 10000);
        return $neg ? -$r : $r;
    }

    /** Divide em n partes iguais; os centavos que sobram vão para as primeiras. */
    public static function dividir(int $centavos, int $n): array
    {
        $base = intdiv($centavos, $n);
        $resto = $centavos - $base * $n;
        $partes = [];
        for ($i = 0; $i < $n; $i++) {
            $partes[] = $base + ($i < $resto ? 1 : 0);
        }
        return $partes;
    }
}

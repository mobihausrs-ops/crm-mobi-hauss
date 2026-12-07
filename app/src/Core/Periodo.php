<?php
// Conversão de datas locais (fuso configurado) para intervalos em UTC usados nas consultas.
declare(strict_types=1);

final class Periodo
{
    /** Datas locais 'YYYY-MM-DD' (de e até, inclusivo) → [inicioUtc|null, fimUtcExclusivo|null]. */
    public static function intervaloUtc(string $de, string $ate): array
    {
        return [self::inicioDoDiaUtc($de), self::inicioDoDiaUtc($ate, 1)];
    }

    /** Mês local 'YYYY-MM' → [inicioUtc, fimUtcExclusivo]. */
    public static function mesUtc(string $mes): array
    {
        $ini = new DateTimeImmutable($mes . '-01 00:00:00', fuso_exibicao());
        $fim = $ini->modify('first day of next month');
        $utc = new DateTimeZone('UTC');
        return [$ini->setTimezone($utc)->format('Y-m-d H:i:s'), $fim->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    public static function dataValida(string $d): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            return false;
        }
        [$a, $m, $dia] = array_map('intval', explode('-', $d));
        return checkdate($m, $dia, $a);
    }

    public static function mesValido(string $m): bool
    {
        return (bool) preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $m);
    }

    /** Hoje no fuso de exibição, 'YYYY-MM-DD'. */
    public static function hojeLocal(): string
    {
        return (new DateTimeImmutable('now', fuso_exibicao()))->format('Y-m-d');
    }

    private static function inicioDoDiaUtc(string $data, int $somarDias = 0): ?string
    {
        if (!self::dataValida($data)) {
            return null;
        }
        $d = new DateTimeImmutable($data . ' 00:00:00', fuso_exibicao());
        if ($somarDias) {
            $d = $d->modify("+$somarDias day");
        }
        return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}

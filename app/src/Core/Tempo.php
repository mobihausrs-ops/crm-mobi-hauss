<?php
// Textos de tempo decorrido ("há 3 dias", "12 min").
declare(strict_types=1);

final class Tempo
{
    /** Tempo desde uma data UTC: "5 min", "3 h", "2 dias". */
    public static function decorrido(?string $utc): string
    {
        if (!$utc) {
            return '';
        }
        $s = max(0, time() - (int) strtotime($utc . ' UTC'));
        if ($s < 3600) {
            return max(1, (int) floor($s / 60)) . ' min';
        }
        if ($s < 86400) {
            return (int) floor($s / 3600) . ' h';
        }
        $d = (int) floor($s / 86400);
        return $d . ($d === 1 ? ' dia' : ' dias');
    }

    public static function ha(?string $utc): string
    {
        $t = self::decorrido($utc);
        return $t === '' ? '' : 'há ' . $t;
    }
}

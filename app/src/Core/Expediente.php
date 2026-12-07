<?php
// Horário comercial: soma de minutos só dentro do expediente (Configurações > Horário comercial).
// Ex.: lead das 22h com a loja abrindo às 8h e alerta de 10 min → alerta às 8h10.
declare(strict_types=1);

final class Expediente
{
    private const DIAS = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex', 6 => 'sab', 7 => 'dom'];
    private static ?array $horario = null;

    /** Para testes: injeta um horário. */
    public static function definirHorario(?array $h): void
    {
        self::$horario = $h;
    }

    private static function horario(): array
    {
        if (self::$horario === null) {
            $h = json_decode((string) ConfiguracaoRepository::get('horario_comercial', '{}'), true);
            self::$horario = is_array($h) ? $h : [];
        }
        return self::$horario;
    }

    /** [abre, fecha] (DateTimeImmutable no fuso local) do dia, ou null se fechado. */
    private static function janela(DateTimeImmutable $dia): ?array
    {
        $h = self::horario()[self::DIAS[(int) $dia->format('N')]] ?? null;
        if (!is_array($h) || count($h) !== 2 || !preg_match('/^\d{2}:\d{2}$/', (string) $h[0]) || !preg_match('/^\d{2}:\d{2}$/', (string) $h[1])) {
            return null;
        }
        [$ha, $ma] = array_map('intval', explode(':', $h[0]));
        [$hf, $mf] = array_map('intval', explode(':', $h[1]));
        $abre = $dia->setTime($ha, $ma);
        $fecha = $dia->setTime($hf, $mf);
        return $fecha > $abre ? [$abre, $fecha] : null;
    }

    /**
     * Momento (UTC 'Y-m-d H:i:s') em que se completam $minutos de expediente a partir de $inicioUtc.
     * Devolve null se não houver nenhum dia de expediente configurado.
     */
    public static function somarMinutos(string $inicioUtc, int $minutos): ?string
    {
        $fuso = fuso_exibicao();
        $t = (new DateTimeImmutable($inicioUtc, new DateTimeZone('UTC')))->setTimezone($fuso);
        $resta = max(0, $minutos) * 60;
        for ($i = 0; $i < 400; $i++) { // no máximo ~1 ano de dias
            $janela = self::janela($t->setTime(0, 0));
            if ($janela !== null) {
                [$abre, $fecha] = $janela;
                $comeco = $t < $abre ? $abre : $t;
                if ($comeco < $fecha) {
                    $disponivel = $fecha->getTimestamp() - $comeco->getTimestamp();
                    if ($resta <= $disponivel) {
                        return $comeco->modify('+' . $resta . ' seconds')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                    }
                    $resta -= $disponivel;
                }
            }
            $t = $t->setTime(0, 0)->modify('+1 day');
        }
        return null;
    }

    /**
     * Minutos de expediente entre dois momentos UTC (tempo de resposta descontando fora do horário comercial).
     * Sem nenhum dia de expediente configurado, devolve os minutos corridos.
     */
    public static function minutosEntre(string $inicioUtc, string $fimUtc): int
    {
        $utc = new DateTimeZone('UTC');
        $ini = (new DateTimeImmutable($inicioUtc, $utc))->setTimezone(fuso_exibicao());
        $fim = (new DateTimeImmutable($fimUtc, $utc))->setTimezone(fuso_exibicao());
        if ($fim <= $ini) {
            return 0;
        }
        $temDia = false;
        foreach (self::DIAS as $d) {
            if (self::janela((new DateTimeImmutable('2026-01-05', fuso_exibicao()))->modify('+' . (array_search($d, self::DIAS, true) - 1) . ' day')) !== null) {
                $temDia = true;
                break;
            }
        }
        if (!$temDia) {
            return intdiv($fim->getTimestamp() - $ini->getTimestamp(), 60);
        }
        $seg = 0;
        $dia = $ini->setTime(0, 0);
        for ($i = 0; $i < 800 && $dia <= $fim; $i++) {
            $j = self::janela($dia);
            if ($j !== null) {
                $a = max($j[0]->getTimestamp(), $ini->getTimestamp());
                $b = min($j[1]->getTimestamp(), $fim->getTimestamp());
                if ($b > $a) {
                    $seg += $b - $a;
                }
            }
            $dia = $dia->modify('+1 day');
        }
        return intdiv($seg, 60);
    }

    /** Agora está dentro do expediente? */
    public static function aberto(?string $agoraUtc = null): bool
    {
        $t = (new DateTimeImmutable($agoraUtc ?? agora_utc(), new DateTimeZone('UTC')))->setTimezone(fuso_exibicao());
        $j = self::janela($t->setTime(0, 0));
        return $j !== null && $t >= $j[0] && $t < $j[1];
    }
}

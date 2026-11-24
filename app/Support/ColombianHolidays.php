<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Calcula los 18 festivos de Colombia de un año según la Ley 51 de 1983 (Ley Emiliani):
 * - Fijos: se celebran en su fecha.
 * - Trasladables: si no caen en lunes, pasan al lunes siguiente.
 * - Religiosos móviles: dependen del Domingo de Pascua; los de Ascensión, Corpus Christi y
 *   Sagrado Corazón también se celebran el lunes siguiente.
 *
 * Código propio, sin dependencias: el Domingo de Pascua se obtiene con el algoritmo gregoriano
 * anónimo (Meeus/Jones/Butcher), válido para cualquier año del calendario gregoriano.
 */
final class ColombianHolidays
{
    private const FIXED = [
        '01-01' => 'Año Nuevo',
        '05-01' => 'Día del Trabajo',
        '07-20' => 'Día de la Independencia',
        '08-07' => 'Batalla de Boyacá',
        '12-08' => 'Inmaculada Concepción',
        '12-25' => 'Navidad',
    ];

    private const MOVABLE_TO_MONDAY = [
        '01-06' => 'Día de los Reyes Magos',
        '03-19' => 'Día de San José',
        '06-29' => 'San Pedro y San Pablo',
        '08-15' => 'Asunción de la Virgen',
        '10-12' => 'Día de la Raza',
        '11-01' => 'Día de Todos los Santos',
        '11-11' => 'Independencia de Cartagena',
    ];

    /** Días contados desde el Domingo de Pascua; los trasladados ya caen en lunes. */
    private const EASTER_OFFSETS = [
        -3 => 'Jueves Santo',
        -2 => 'Viernes Santo',
        43 => 'Ascensión del Señor',
        64 => 'Corpus Christi',
        71 => 'Sagrado Corazón de Jesús',
    ];

    /**
     * Festivos del año ordenados por fecha.
     *
     * @return array<string, string> fecha Y-m-d => nombre
     */
    public static function for(int $year): array
    {
        if ($year < 1984 || $year > 2200) {
            throw new InvalidArgumentException('El año debe estar entre 1984 y 2200.');
        }

        $holidays = [];

        foreach (self::FIXED as $monthDay => $name) {
            $holidays["{$year}-{$monthDay}"] = $name;
        }

        foreach (self::MOVABLE_TO_MONDAY as $monthDay => $name) {
            $date = CarbonImmutable::parse("{$year}-{$monthDay}");
            $holidays[($date->isMonday() ? $date : $date->next(CarbonImmutable::MONDAY))->toDateString()] = $name;
        }

        $easter = self::easterSunday($year);
        foreach (self::EASTER_OFFSETS as $days => $name) {
            $holidays[$easter->addDays($days)->toDateString()] = $name;
        }

        ksort($holidays);

        return $holidays;
    }

    /** Domingo de Pascua (algoritmo gregoriano anónimo). */
    public static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}

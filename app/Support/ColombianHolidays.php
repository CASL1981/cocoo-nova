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
 *
 * Ejemplo 2026 (Pascua = domingo 5 de abril):
 * - Fijos: 01/01, 01/05, 20/07, 07/08, 08/12 y 25/12.
 * - Trasladables: Reyes 06/01 (martes) → lunes 12/01; San José 19/03 (jueves) → 23/03;
 *   San Pedro 29/06 ya es lunes → 29/06; Asunción 15/08 (sábado) → 17/08; Raza 12/10 ya es lunes;
 *   Todos los Santos 01/11 (domingo) → 02/11; Cartagena 11/11 (miércoles) → 16/11.
 * - Pascua: Jueves Santo 02/04 (−3), Viernes Santo 03/04 (−2), Ascensión 18/05 (+43),
 *   Corpus Christi 08/06 (+64), Sagrado Corazón 15/06 (+71).
 *
 * La usan GenerateColombianHolidays (botón "Generar festivos de Colombia") y HolidaySeeder; solo
 * propone fechas: los días no hábiles reales son los guardados en la tabla holidays (BusinessDays).
 */
final class ColombianHolidays
{
    /** Festivos de fecha fija (mes-día): se celebran el día exacto aunque caigan en domingo. */
    private const FIXED = [
        '01-01' => 'Año Nuevo',
        '05-01' => 'Día del Trabajo',
        '07-20' => 'Día de la Independencia',
        '08-07' => 'Batalla de Boyacá',
        '12-08' => 'Inmaculada Concepción',
        '12-25' => 'Navidad',
    ];

    /**
     * Festivos de la Ley Emiliani (mes-día original): si la fecha no es lunes se corren al lunes
     * siguiente (ej. jueves 19/03/2026 → lunes 23/03/2026); si ya es lunes se quedan.
     */
    private const MOVABLE_TO_MONDAY = [
        '01-06' => 'Día de los Reyes Magos',
        '03-19' => 'Día de San José',
        '06-29' => 'San Pedro y San Pablo',
        '08-15' => 'Asunción de la Virgen',
        '10-12' => 'Día de la Raza',
        '11-01' => 'Día de Todos los Santos',
        '11-11' => 'Independencia de Cartagena',
    ];

    /**
     * Días contados desde el Domingo de Pascua; los trasladados ya caen en lunes.
     * Ascensión es jueves +39 días y se corre al lunes (+43); Corpus Christi es jueves +60 → lunes +64;
     * Sagrado Corazón es viernes +68 → lunes +71.
     */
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
     * Rango admitido: 1984 (primer año completo de la Ley 51 de 1983) a 2200; fuera de él lanza
     * InvalidArgumentException. Si dos festivos caen el mismo lunes (ej. 2014: San Pedro 29/06 domingo
     * → 30/06 y Sagrado Corazón también 30/06) la fecha aparece una sola vez con el último nombre
     * asignado, así que el año puede tener menos de 18 entradas.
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

    /**
     * Domingo de Pascua (algoritmo gregoriano anónimo): solo divisiones enteras y residuos.
     * a = posición en el ciclo lunar de 19 años; b, c = siglo y año del siglo; d, e, f, g = correcciones
     * de los años bisiestos seculares y de la órbita lunar; h = días desde el equinoccio hasta la luna
     * llena pascual; l = días hasta el domingo siguiente; m = corrección para casos límite.
     * Mes = (h + l − 7m + 114) div 31; día = ((h + l − 7m + 114) mod 31) + 1.
     *
     * Ejemplo 2026: a=12, b=20, c=26, d=5, e=0, f=1, g=6, h=12, i=6, k=2, l=2, m=0;
     * h + l − 7m + 114 = 128 → mes 128 div 31 = 4 (abril), día (128 mod 31) + 1 = 5 → 5 de abril de 2026.
     */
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

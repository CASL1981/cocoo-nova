<?php

namespace Database\Seeders;

use App\Actions\Holidays\GenerateColombianHolidays;
use Illuminate\Database\Seeder;

/**
 * Festivos de Colombia del año anterior, el actual y el siguiente (Ley 51 de 1983).
 * Idempotente: solo agrega las fechas que faltan, como el botón "Generar festivos de Colombia".
 * Un festivo eliminado en pantalla no se vuelve a crear (la Action lo respeta).
 */
class HolidaySeeder extends Seeder
{
    /**
     * Genera tres años alrededor del actual. Ejemplo: corriendo en 2026 genera 2025, 2026 y 2027
     * (18 festivos por año), suficiente para los cálculos de días hábiles (BusinessDays) cercanos.
     */
    public function run(GenerateColombianHolidays $generateHolidays): void
    {
        $year = (int) now()->year;

        foreach ([$year - 1, $year, $year + 1] as $seedYear) {
            $generateHolidays->execute($seedYear);
        }
    }
}

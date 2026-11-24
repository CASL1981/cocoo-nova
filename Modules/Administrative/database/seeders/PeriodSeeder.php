<?php

namespace Modules\Administrative\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Administrative\App\Actions\GeneratePeriods;

/**
 * Períodos de requisiciones del año en curso y del siguiente con la frecuencia de los parámetros del proceso
 * (bimestral al iniciar). Se genera también el año siguiente porque sus primeros pedidos se hacen en diciembre
 * (ENE–FEB se pide del 1 al corte de diciembre). No son datos reales sino calculados: equivale al botón
 * "Generar períodos del año". Idempotente.
 */
class PeriodSeeder extends Seeder
{
    public function run(GeneratePeriods $generatePeriods): void
    {
        $created = $generatePeriods->execute((int) now()->year) + $generatePeriods->execute((int) now()->year + 1);

        $this->command->info("Períodos de requisiciones creados: {$created}.");
    }
}

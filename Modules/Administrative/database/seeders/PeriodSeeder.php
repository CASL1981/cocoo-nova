<?php

namespace Modules\Administrative\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Administrative\App\Actions\GeneratePeriods;

/**
 * Períodos de requisiciones del año en curso y del siguiente con la frecuencia de los parámetros del proceso
 * (bimestral al iniciar). Se genera también el año siguiente porque sus primeros pedidos se hacen en diciembre
 * (ENE–FEB se pide del 1 al corte de diciembre). No son datos reales sino calculados: equivale al botón
 * "Generar períodos del año". Idempotente.
 *
 * Frecuencia: AdministrativeSettings::period_months (valor inicial 2 = bimestral, en la migración de settings del
 * módulo). Corre después de los artículos y antes de RequisitionHistorySeeder, que necesita los períodos del
 * historial (JUL–AGO, SEP–OCT y NOV–DIC 2026).
 */
class PeriodSeeder extends Seeder
{
    /**
     * Genera los períodos que falten del año actual y del siguiente; GeneratePeriods continúa desde el último
     * período existente, por eso volver a correrlo no crea duplicados (devuelve 0). Ej. en 2026 con frecuencia 2:
     * 6 períodos de 2026 + 6 de 2027 = 12 la primera vez.
     */
    public function run(GeneratePeriods $generatePeriods): void
    {
        $created = $generatePeriods->execute((int) now()->year) + $generatePeriods->execute((int) now()->year + 1);

        $this->command->info("Períodos de requisiciones creados: {$created}.");
    }
}

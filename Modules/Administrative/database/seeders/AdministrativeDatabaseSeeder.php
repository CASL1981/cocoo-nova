<?php

namespace Modules\Administrative\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos iniciales del módulo Administrativo. Requiere los proveedores (ProviderSeeder), los usuarios
 * y las características (CharacteristicSeeder) ya sembrados.
 */
class AdministrativeDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // RequisitionManagerSeeder requiere los cargos (PositionSeeder corre antes en DatabaseSeeder).
        $this->call([AdministrativeArticleSeeder::class, PriceListSeeder::class, PeriodSeeder::class, RequisitionManagerSeeder::class]);

        // Historial de consumo del sistema anterior (requisiciones iniciales Cerradas). Va antes de las requisiciones
        // de prueba, que no repiten empleado y categoría ya cargados en el período.
        $this->call(RequisitionHistorySeeder::class);

        // Reevaluación de proveedores (FO-400-38): criterios y reevaluaciones ya hechas en Excel (OASIS 2026).
        $this->call([ReevaluationCriterionSeeder::class, ReevaluationHistorySeeder::class]);

        // Datos de prueba, nunca en producción: saldos de kardex aleatorios mientras no existan los reales y
        // requisiciones revisadas del período anterior (para probar "Copiar mi requisición anterior").
        if (! app()->isProduction()) {
            $this->call([KardexDemoSeeder::class, RequisitionDemoSeeder::class]);
        }
    }
}

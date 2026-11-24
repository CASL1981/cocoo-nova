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

        // Datos de prueba, nunca en producción: saldos de kardex aleatorios mientras no existan los reales y
        // requisiciones revisadas del período anterior (para probar "Copiar mi requisición anterior").
        if (! app()->isProduction()) {
            $this->call([KardexDemoSeeder::class, RequisitionDemoSeeder::class]);
        }
    }
}

<?php

namespace Modules\Pharmacy\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Agotados ficticios para desarrollo (no hay agotados reales en DB.xlsx). Lo llama PharmacyDatabaseSeeder, que se
 * corre a mano; no es idempotente: cada ejecución agrega 50 más.
 */
class StockOutSeeder extends Seeder
{
    /**
     * Crea 50 agotados Activos con StockOutFactory. Cada uno tiene un generic_code único al azar entre 100000 y
     * 99999999, así se respeta la regla de máximo un agotado activo por código genérico (salvo una coincidencia
     * improbable con agotados de una ejecución anterior).
     */
    public function run(): void
    {
        StockOut::factory()
            ->count(50)
            ->create();
    }
}

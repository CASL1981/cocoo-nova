<?php

namespace Modules\Pharmacy\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos de prueba del módulo Farmacia (agotados y pendientes ficticios de las factories). DatabaseSeeder no lo
 * llama: Farmacia no tiene carga inicial real en DB.xlsx; se corre a mano en desarrollo con
 * `php artisan db:seed --class="Modules\Pharmacy\Database\Seeders\PharmacyDatabaseSeeder"`.
 */
class PharmacyDatabaseSeeder extends Seeder
{
    /**
     * Siembra primero los agotados y luego los pendientes (PendingSeeder asegura por su cuenta sedes y opciones).
     */
    public function run(): void
    {
        $this->call([
            StockOutSeeder::class,
            PendingSeeder::class,
        ]);
    }
}

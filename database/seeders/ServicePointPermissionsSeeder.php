<?php

namespace Database\Seeders;

use App\Actions\Permissions\SeedModulePermissions;
use Illuminate\Database\Seeder;

/**
 * Siembra solo los permisos del módulo `service-points` (Sedes).
 *
 * Seeder individual heredado: DatabaseSeeder ya no lo llama porque AllModulePermissionsSeeder
 * cubre todos los módulos del catálogo. No crea sedes (eso es ServicePointSeeder). Idempotente.
 */
class ServicePointPermissionsSeeder extends Seeder
{
    /**
     * Crea las acciones del catálogo para el módulo de Sedes y limpia la caché de Spatie.
     */
    public function run(): void
    {
        (new SeedModulePermissions)->execute('service-points');
    }
}

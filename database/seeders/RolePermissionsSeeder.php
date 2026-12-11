<?php

namespace Database\Seeders;

use App\Actions\Permissions\SeedModulePermissions;
use Illuminate\Database\Seeder;

/**
 * Siembra solo los permisos del módulo `roles` (roles-read, roles-create…).
 *
 * Seeder individual heredado: DatabaseSeeder ya no lo llama porque AllModulePermissionsSeeder
 * cubre todos los módulos del catálogo. No crea roles (eso es RoleSeeder). Idempotente.
 */
class RolePermissionsSeeder extends Seeder
{
    /**
     * Crea las acciones del catálogo para el módulo de Roles y limpia la caché de Spatie.
     */
    public function run(): void
    {
        (new SeedModulePermissions)->execute('roles');
    }
}

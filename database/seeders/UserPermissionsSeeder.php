<?php

namespace Database\Seeders;

use App\Actions\Permissions\SeedModulePermissions;
use Illuminate\Database\Seeder;

/**
 * Siembra solo los permisos del módulo `users` (Usuarios).
 *
 * Seeder individual heredado: DatabaseSeeder ya no lo llama porque AllModulePermissionsSeeder
 * cubre todos los módulos del catálogo. No crea usuarios (eso es UserSeeder). Idempotente.
 */
class UserPermissionsSeeder extends Seeder
{
    /**
     * Crea las acciones del catálogo para el módulo de Usuarios y limpia la caché de Spatie.
     */
    public function run(): void
    {
        (new SeedModulePermissions)->execute('users');
    }
}

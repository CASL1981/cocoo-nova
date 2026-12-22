<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Permissions\SeedModulePermissions;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

/**
 * Siembra los permisos de todos los módulos declarados en PermissionCatalog.
 *
 * Centraliza la creación de permisos para que agregar un módulo al catálogo
 * sea suficiente, tanto en producción como en la suite de tests. Es idempotente:
 * tras agregar un módulo basta con volver a ejecutarlo.
 *
 * Orden: es el primero de DatabaseSeeder (RoleSeeder necesita los permisos ya creados) y también
 * corre en el beforeEach de tests/Pest.php. Ejemplo: con 25 módulos y 8 acciones
 * (read, create, update, delete, toggle, process, reverse, import) crea 25 × 8 = 200 permisos.
 */
final class AllModulePermissionsSeeder extends Seeder
{
    /**
     * Crea los permisos `{modulo}-{accion}` que falten y entrega el catálogo completo al Administrador.
     *
     * En un `migrate:fresh --seed` el rol Administrador aún no existe cuando corre este seeder (lo
     * crea RoleSeeder después): el `?->` evita el error y RoleSeeder le asigna los permisos.
     */
    public function run(SeedModulePermissions $seeder): void
    {
        // Cada módulo recibe todas las acciones del catálogo.
        foreach (array_keys(PermissionCatalog::MODULES) as $module) {
            $seeder->execute($module);
        }

        // El Administrador recibe siempre el catálogo completo, también los módulos nuevos.
        Role::where('name', 'Administrador')->first()?->syncPermissions(
            collect(PermissionCatalog::MODULES)->keys()
                ->flatMap(fn (string $module) => PermissionCatalog::allForModule($module))
                ->all()
        );
    }
}

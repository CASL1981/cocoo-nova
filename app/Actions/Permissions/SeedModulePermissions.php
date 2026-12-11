<?php

namespace App\Actions\Permissions;

use App\Support\PermissionCatalog;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crea los permisos de Spatie de un módulo: uno por cada acción de PermissionCatalog::ACTIONS
 * (read, create, update, delete, toggle, process, reverse, import), con nombre "{modulo}-{accion}".
 * Ej.: "stock-outs" → stock-outs-read, stock-outs-create, …, stock-outs-import (8 permisos).
 *
 * Idempotente (firstOrCreate): se puede correr en cada migrate:fresh --seed y en el beforeEach
 * de las pruebas. La llaman AllModulePermissionsSeeder y tests/Pest.php.
 */
final class SeedModulePermissions
{
    /**
     * @param  string  $module  Slug del módulo tal como está en PermissionCatalog::MODULES.
     * @param  string  $guard  Guard de Spatie; "web" por defecto (la app no usa otro).
     */
    public function execute(string $module, string $guard = 'web'): void
    {
        foreach (array_keys(PermissionCatalog::ACTIONS) as $action) {
            Permission::firstOrCreate([
                'name' => PermissionCatalog::permissionName($module, $action),
                'guard_name' => $guard,
            ]);
        }

        // Obligatorio tras crear permisos fuera del flujo normal de Spatie (documentado por el paquete)
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

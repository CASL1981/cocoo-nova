<?php

namespace Modules\Shopping\Database\Seeders;

use App\Actions\Permissions\SeedModulePermissions;
use Illuminate\Database\Seeder;

/**
 * Crea solo los permisos del módulo Productos (slug `products`: products-read, products-create, …, una por cada
 * acción de PermissionCatalog). DatabaseSeeder no lo usa: AllModulePermissionsSeeder ya siembra todos los módulos;
 * queda para resembrar este módulo a mano. Idempotente (SeedModulePermissions usa firstOrCreate).
 */
class ProductPermissionsSeeder extends Seeder
{
    /**
     * Siembra los permisos de `products` con el guard web por defecto.
     */
    public function run(): void
    {
        (new SeedModulePermissions)->execute('products');
    }
}

<?php

namespace Modules\Shopping\Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos iniciales del módulo Compras (Shopping): hoy solo el catálogo de productos. DatabaseSeeder lo llama después
 * de UserSeeder, ProcessDirectorSeeder y CompanySettingsSeeder. Los permisos del módulo los siembra
 * AllModulePermissionsSeeder; los proveedores comerciales, ProviderSeeder.
 */
class ShoppingDatabaseSeeder extends Seeder
{
    /**
     * Siembra el catálogo de productos (DB.xlsx o factory, ver ProductSeeder).
     */
    public function run(): void
    {
        $this->call([
            ProductSeeder::class,
        ]);
    }
}

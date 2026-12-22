<?php

namespace Database\Seeders;

use App\Actions\Permissions\SeedModulePermissions;
use Illuminate\Database\Seeder;

/**
 * Siembra solo los permisos del módulo `characteristics` (characteristics-read, -create…).
 *
 * Seeder individual heredado: DatabaseSeeder ya no lo llama porque AllModulePermissionsSeeder
 * crea los permisos de todos los módulos del catálogo. Sirve para correrlo a mano
 * (php artisan db:seed --class=CharacteristicPermissionsSeeder). Idempotente (firstOrCreate).
 */
class CharacteristicPermissionsSeeder extends Seeder
{
    /** Crea las acciones del catálogo para el módulo de Características y limpia la caché de Spatie. */
    public function run(): void
    {
        (new SeedModulePermissions)->execute('characteristics');
    }
}

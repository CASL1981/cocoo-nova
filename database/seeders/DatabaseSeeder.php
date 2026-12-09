<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Administrative\Database\Seeders\AdministrativeDatabaseSeeder;
use Modules\Administrative\Database\Seeders\EvaluationCriterionSeeder;
use Modules\HumanResources\Database\Seeders\PositionSeeder;
use Modules\Shopping\Database\Seeders\ShoppingDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Permisos del catálogo y luego los roles de la organización con los suyos (RoleSeeder::ROLES).
        $this->call([AllModulePermissionsSeeder::class, RoleSeeder::class, ServicePointSeeder::class, ProcessSeeder::class,
            CharacteristicOptionSeeder::class, ReferenceCatalogSeeder::class, HolidaySeeder::class]);

        // Cargos del organigrama vigente (Talento Humano → Características → Cargos): los usuarios los referencian.
        $this->call(PositionSeeder::class);

        // Datos reales desde database/DB.xlsx (una hoja por tabla): usuarios, productos, proveedores y artículos.
        $this->call(UserSeeder::class);

        // Directores de cada proceso y reemplazos (hojas processes y process_substitutions): revisan requisiciones.
        $this->call(ProcessDirectorSeeder::class);

        // Contacto de la empresa y oficial de cumplimiento principal (requiere los usuarios).
        $this->call(CompanySettingsSeeder::class);

        // Catálogo real desde database/DB.xlsx (o factory si el archivo no existe).
        $this->call(ShoppingDatabaseSeeder::class);

        // Histórico 2024-2025 del FO-300-01 (archivos de doc/, solo si están en el equipo). Va antes de los
        // proveedores 2026 para que la numeración de versiones y los años informativos queden en orden.
        if (ProviderHistorySeeder::sourcesExist()) {
            $this->call(ProviderHistorySeeder::class);
        }

        // Criterios de evaluación de proveedores (FO-400-37): antes de los proveedores, que pueden traer el suyo.
        $this->call(EvaluationCriterionSeeder::class);

        // Proveedores (básicos y FO-300-01 2026 vigentes), con COODESCOR.
        $this->call(ProviderSeeder::class);

        // Artículos de aseo, papelería y cafetería (requiere los proveedores).
        $this->call(AdministrativeDatabaseSeeder::class);

        // Cargos que verifican cada tipo de proveedor (Datos de la empresa → Revisión del FO-300-01).
        $this->call(ProviderVerifierSeeder::class);
    }
}

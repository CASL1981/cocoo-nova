<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Administrative\Database\Seeders\AdministrativeDatabaseSeeder;
use Modules\Administrative\Database\Seeders\EvaluationCriterionSeeder;
use Modules\HumanResources\Database\Seeders\ContractDemoSeeder;
use Modules\HumanResources\Database\Seeders\EmployeeSeeder;
use Modules\HumanResources\Database\Seeders\PositionSeeder;
use Modules\Sales\Database\Seeders\CustomerSeeder;
use Modules\Sales\Database\Seeders\CustomerSellerSeeder;
use Modules\Sales\Database\Seeders\CustomerVerifierSeeder;
use Modules\Shopping\Database\Seeders\ShoppingDatabaseSeeder;

/**
 * Orquestador de `php artisan migrate:fresh --seed`: el ORDEN de las llamadas es la lista de dependencias.
 *
 * 1. Catálogos sin dependencias: permisos → roles → sedes → procesos → características y opciones
 *    (CharacteristicOptionSeeder llama primero a CharacteristicSeeder) → países/ciudades/CIIU → festivos.
 * 2. Cargos (PositionSeeder) → usuarios (UserSeeder, usa roles, sedes, procesos y cargos) → directores y
 *    reemplazos (usa procesos y usuarios) → Datos de la empresa (usa usuarios).
 * 3. Productos → histórico 2024-2025 de proveedores (opcional) → criterios FO-400-37 → proveedores →
 *    módulo Administrativo (artículos, listas de precios, períodos, requisiciones…) → verificadores → clientes.
 *
 * Los datos reales salen de database/DB.xlsx (DatabaseWorkbook): sin ese archivo fallan los seeders
 * que lo leen. Los seeders de demostración (kardex y requisiciones de prueba) solo corren fuera de
 * producción (ver AdministrativeDatabaseSeeder).
 *
 * WithoutModelEvents apaga los eventos de modelo durante la siembra: no corren observers (por eso
 * UserSeeder sincroniza los roles de Spatie a mano) ni los eventos que llenan created_by/updated_by.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Siembra la base completa en el orden de dependencias descrito en la clase.
     */
    public function run(): void
    {
        // Permisos del catálogo y luego los roles de la organización con los suyos (RoleSeeder::ROLES).
        // Sedes, procesos, características (con sus opciones), ubicación geográfica + CIIU y festivos
        // no dependen de nada más y los necesitan los seeders siguientes.
        $this->call([AllModulePermissionsSeeder::class, RoleSeeder::class, ServicePointSeeder::class, ProcessSeeder::class,
            CharacteristicOptionSeeder::class, ReferenceCatalogSeeder::class, HolidaySeeder::class]);

        // Cargos del organigrama vigente (Talento Humano → Características → Cargos): los usuarios los referencian.
        $this->call(PositionSeeder::class);

        // Datos reales desde database/DB.xlsx (una hoja por tabla). Aquí la hoja users; productos,
        // proveedores y artículos se cargan más abajo con sus propios seeders.
        $this->call(UserSeeder::class);

        // Empleados (hoja hr_employees, si existe) y el cargo de cada usuario: el cargo vive en el empleado enlazado.
        $this->call(EmployeeSeeder::class);

        // Directores de cada proceso y reemplazos (hojas processes y process_substitutions): revisan requisiciones.
        $this->call(ProcessDirectorSeeder::class);

        // Contacto de la empresa y oficial de cumplimiento principal (requiere los usuarios).
        $this->call(CompanySettingsSeeder::class);

        // Catálogo de productos (hoja shopping_products de DB.xlsx; ProductSeeder usa la factory si el archivo no existe).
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

        // Artículos de aseo, papelería y cafetería (requiere los proveedores), listas de precios, períodos,
        // gestores de requisiciones, historial de consumo y reevaluaciones; demos solo fuera de producción.
        $this->call(AdministrativeDatabaseSeeder::class);

        // Cargos que verifican cada tipo de proveedor (Datos de la empresa → Revisión del FO-300-01).
        // Solo requiere los cargos; va al final porque no lo necesita ningún otro seeder.
        $this->call(ProviderVerifierSeeder::class);
        $this->call(CustomerVerifierSeeder::class);
        $this->call(CustomerSellerSeeder::class);

        // Clientes de Ventas (hojas sales_customers y sales_customer_shareholders; usa municipios y características).
        // Si DB.xlsx aún no tiene las hojas, se omite con un aviso.
        $this->call(CustomerSeeder::class);

        // Contratos de ejemplo de Talento Humano (uno por plantilla), solo fuera de producción.
        $this->call(ContractDemoSeeder::class);
    }
}

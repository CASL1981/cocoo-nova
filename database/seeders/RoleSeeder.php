<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

/**
 * Roles iniciales de la organización con sus permisos. Fuente única de los roles que crea
 * `migrate:fresh --seed`; requiere los permisos ya sembrados (AllModulePermissionsSeeder).
 *
 * Es idempotente y sincroniza: los permisos de cada rol quedan exactamente como se definen aquí.
 *
 * Hacer requisiciones (Mis requisiciones) no es un permiso de rol: lo habilita el campo
 * `can_request_supplies` de cada usuario (columna del mismo nombre en la hoja users de DB.xlsx).
 * Ser oficial de cumplimiento tampoco: lo define Datos de la empresa (CompanySettingsSeeder); el rol
 * solo le da acceso a los listados de proveedores donde da el visto bueno.
 */
final class RoleSeeder extends Seeder
{
    /** Nombre del rol con todos los permisos (AllModulePermissionsSeeder lo busca con el mismo texto). */
    public const ADMIN = Role::ADMINISTRATOR;

    /**
     * Rol => módulos con todas sus acciones (`modules`) y permisos puntuales (`permissions`).
     * El Administrador recibe siempre el catálogo completo (ver run()).
     *
     * @var array<string, array{modules?: list<string>, permissions?: list<string>}>
     */
    public const ROLES = [
        self::ADMIN => [],
        // Funciones básicas de Farmacia: crear, editar y terminar (enviar) los pendientes de su sede.
        'Director de servicio farmacéutico' => ['permissions' => self::BASIC_PENDINGS],
        'Auxiliar de servicio farmacéutico' => ['permissions' => self::BASIC_PENDINGS],
        // Todo el módulo de Farmacia (agotados, pendientes, gestión de Oficina Principal y productos nuevos).
        'Analista de servicio farmacéutico' => ['modules' => PermissionCatalog::GROUPS['Farmacia']],
        // Oficial de cumplimiento (principal o suplente): consulta de proveedores de ambos procesos.
        'Analista de contratación' => ['permissions' => self::COMPLIANCE],
        'Coordinador SSTSG' => ['permissions' => self::COMPLIANCE],
        // Todo el módulo Administrativo (proveedores, artículos, kardex, listas de precios, períodos y requisiciones).
        'Auxiliar Administrativo' => ['modules' => PermissionCatalog::GROUPS['Administrativo']],
        'Secretaria' => ['modules' => PermissionCatalog::GROUPS['Administrativo']],
        // Todo Talento Humano (empleados con datos sensibles, hoja de vida, contratos, evaluaciones y su configuración;
        // decisión del 2026-12-18).
        'Analista de Talento Humano' => ['modules' => PermissionCatalog::GROUPS['Talento Humano']],
    ];

    /** Pendientes de farmacia: consultar, crear, editar (agregar ítems) y eliminar los propios. */
    private const BASIC_PENDINGS = ['pendings-read', 'pendings-create', 'pendings-update', 'pendings-delete'];

    /** Listados de proveedores y clientes donde el oficial de cumplimiento revisa los formatos de vinculación (PEP). */
    private const COMPLIANCE = ['administrative-providers-read', 'commercial-providers-read', 'customers-read'];

    /**
     * Crea los roles faltantes y SINCRONIZA sus permisos: un permiso agregado a mano en pantalla a uno
     * de estos roles se pierde en la siguiente ejecución (ROLES es la fuente única). Los roles que no
     * están en ROLES no se tocan.
     */
    public function run(): void
    {
        foreach (self::ROLES as $name => $definition) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

            $role->syncPermissions($name === self::ADMIN ? self::allPermissions() : self::permissionsFor($definition));
        }
    }

    /**
     * Nombres de permiso de una definición de ROLES: todas las acciones de cada módulo de `modules`
     * más los permisos sueltos de `permissions`, sin repetidos.
     * Ejemplo: ['modules' => ['kardex'], 'permissions' => ['pendings-read']] → kardex-read, kardex-create,
     * … (las 8 acciones del catálogo) y pendings-read.
     *
     * @param  array{modules?: list<string>, permissions?: list<string>}  $definition
     * @return list<string>
     */
    public static function permissionsFor(array $definition): array
    {
        return array_values(collect($definition['modules'] ?? [])
            ->flatMap(fn (string $module): array => PermissionCatalog::allForModule($module))
            ->merge($definition['permissions'] ?? [])
            ->unique()
            ->all());
    }

    /**
     * Catálogo completo: todas las acciones de todos los módulos de PermissionCatalog::MODULES.
     *
     * @return list<string>
     */
    private static function allPermissions(): array
    {
        return array_values(collect(PermissionCatalog::MODULES)->keys()
            ->flatMap(fn (string $module): array => PermissionCatalog::allForModule($module))
            ->all());
    }
}

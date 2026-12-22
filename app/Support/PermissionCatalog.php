<?php

namespace App\Support;

/**
 * Fuente única de los permisos de Spatie: cada permiso es "{módulo}-{acción}" (ej. stock-outs-toggle) y se
 * siembra para TODOS los módulos × TODAS las acciones (SeedModulePermissions desde AllModulePermissionsSeeder,
 * también en el beforeEach de las pruebas). Con 25 módulos y 8 acciones hay 200 permisos.
 *
 * Nada se deriva de las rutas: un módulo nuevo se agrega en MODULES, MODULE_ICONS y en un grupo de GROUPS.
 * Lo usan las Policies (ChecksModulePermissions), el middleware module.permission (EnsureModulePermission,
 * con ROUTE_ACTION_MAP) y la matriz de permisos de Roles (groupedModules()).
 */
final class PermissionCatalog
{
    /**
     * Acciones de cada módulo => etiqueta corta de la columna en la matriz de Roles. Significado general:
     * read consultar, create crear (y duplicar), update editar, delete eliminar (lógico), toggle activar o
     * inactivar, process ejecutar el paso del proceso (verificar, asignar, finalizar…), reverse deshacer
     * (restaurar eliminados, reabrir, devolver a borrador) e import cargar desde Excel/CSV.
     */
    public const ACTIONS = [
        'read' => 'Leer',
        'create' => 'Crear',
        'update' => 'Editar',
        'delete' => 'Elim.',
        'toggle' => 'Act./Ina.',
        'process' => 'Proces.',
        'reverse' => 'Rever.',
        'import' => 'Impor.',
    ];

    // Agrega aquí cada módulo nuevo del sistema (slug => nombre visible). El slug es el prefijo del permiso y
    // debe ser el primer segmento del nombre de ruta (stock-outs.index) para que module.permission lo verifique.
    public const MODULES = [
        'users' => 'Usuarios',
        'roles' => 'Roles',
        'service-points' => 'Centros de costos',
        'products' => 'Productos',
        'characteristics' => 'Características',
        // Procesos (áreas) y sus directores; los reemplazos llevan línea propia porque los
        // registra el Administrador y definen quién aprueba las requisiciones.
        'processes' => 'Procesos',
        'process-substitutions' => 'Reemplazos de directores',
        // Configuración global con los datos de la empresa: ver (read) y editar (update).
        'company-settings' => 'Datos de la empresa',
        // Países, departamentos y ciudades (una sola tabla jerárquica) que usan los formularios.
        'geographic-locations' => 'Ubicación geográfica',
        // Catálogo CIIU de la DIAN que usa el FO-300-01 (importable con el listado oficial).
        'economic-activities' => 'Actividades económicas (CIIU)',
        // Días no hábiles para los plazos de la aplicación (BusinessDays); create también genera los de un año por ley.
        'holidays' => 'Festivos',
        'stock-outs' => 'Agotados',
        'pendings' => 'Pendientes',
        // Gestión de Oficina Principal: carga del inventario del ERP, asignación de stock (process)
        // y corrección de cantidades enviadas (reverse).
        'inventory-balances' => 'Inventario disponible',
        // Productos nuevos sin codificar: las farmacias solicitan (create/update/delete) y Oficina
        // Principal asocia el ítem, asigna unidades y TB y rechaza (process) o corrige (reverse).
        'new-products' => 'Productos nuevos',
        // Proveedores (formato FO-300-01): una línea por proceso que los gestiona. Registrar (create),
        // editar el borrador y enviarlo (update), verificar o rechazar (process), devolver a borrador
        // y restaurar (reverse) y activar/inactivar la vinculación (toggle). Aprueba el director del proceso.
        'administrative-providers' => 'Proveedores administrativos',
        // Criterios de evaluación de proveedores (FO-400-37): bienes y servicios con su impacto; cada proveedor
        // administrativo tiene uno.
        'provider-evaluation-criteria' => 'Criterios de evaluación de proveedores',
        // Reevaluación de proveedores de impacto alto (FO-400-38): read consulta, create crea, update califica el
        // Borrador, delete elimina un Borrador, process finaliza y reverse reabre una finalizada.
        'provider-reevaluations' => 'Reevaluación de proveedores',
        // Catálogo de artículos de aseo, papelería y cafetería para las requisiciones.
        'supply-articles' => 'Artículos (aseo, papelería y cafetería)',
        // Kardex de inventario propio: read consulta, create registra movimientos, reverse anula, import saldos iniciales.
        'kardex' => 'Kardex de inventario propio',
        // Listas de precios por proveedor (valores antes de IVA) para requisiciones y órdenes de compra.
        'price-lists' => 'Listas de precios',
        // Períodos y requisiciones: read consulta todas, create/update/delete períodos y parámetros, process habilita
        // extraordinarias, reverse devuelve una enviada a borrador. Mis requisiciones no usa permiso (can_request_supplies).
        'supply-periods' => 'Períodos y requisiciones',
        'purchase-orders' => 'Órdenes de compra',
        'commercial-providers' => 'Proveedores comerciales',
        // Talento Humano: listas propias del área (ej. Cargos con proceso y jefe inmediato).
        'hr-characteristics' => 'Características de talento humano',
        // Empleados (independientes de los usuarios): process = ver datos sensibles (PEP, población especial; luego
        // salario y salud). No se eliminan: se inactivan.
        'employees' => 'Empleados',
        'employee-evaluations' => 'Evaluaciones de empleados',
        'evaluation-levels' => 'Niveles de evaluación',
        'employee-contracts' => 'Contratos de empleados',
        'customers' => 'Clientes',
    ];

    // Íconos de Bootstrap Icons por acción (encabezados de la matriz de permisos de Roles).
    public const ACTION_ICONS = [
        'read' => 'bi-eye',
        'create' => 'bi-plus-circle',
        'update' => 'bi-pencil-square',
        'delete' => 'bi-trash3',
        'toggle' => 'bi-power',
        'process' => 'bi-play-circle',
        'reverse' => 'bi-arrow-counterclockwise',
        'import' => 'bi-upload',
    ];

    // Íconos por módulo en la matriz de Roles; un módulo sin ícono usa bi-grid-3x3-gap-fill en la vista.
    public const MODULE_ICONS = [
        'users' => 'bi-people-fill',
        'roles' => 'bi-shield-lock-fill',
        'service-points' => 'bi-geo-alt-fill',
        'products' => 'bi-box-seam-fill',
        'processes' => 'bi-diagram-3-fill',
        'process-substitutions' => 'bi-person-gear',
        'company-settings' => 'bi-building-gear',
        'geographic-locations' => 'bi-globe-americas',
        'economic-activities' => 'bi-briefcase',
        'holidays' => 'bi-calendar-event',
        'stock-outs' => 'bi-exclamation-octagon-fill',
        'pendings' => 'bi-clipboard2-pulse-fill',
        'inventory-balances' => 'bi-boxes',
        'new-products' => 'bi-bag-plus-fill',
        'administrative-providers' => 'bi-briefcase-fill',
        'provider-evaluation-criteria' => 'bi-clipboard-data',
        'provider-reevaluations' => 'bi-clipboard-check',
        'supply-articles' => 'bi-basket',
        'kardex' => 'bi-journal-text',
        'price-lists' => 'bi-tags',
        'supply-periods' => 'bi-calendar3',
        'purchase-orders' => 'bi-receipt',
        'commercial-providers' => 'bi-truck',
        'hr-characteristics' => 'bi-person-badge',
        'employees' => 'bi-people',
        'employee-evaluations' => 'bi-clipboard-check',
        'evaluation-levels' => 'bi-sliders',
        'employee-contracts' => 'bi-file-earmark-text',
        'customers' => 'bi-person-lines-fill',
    ];

    // Traduce el último segmento del nombre de ruta a una acción del catálogo (middleware module.permission).
    // Ej.: stock-outs.index → stock-outs-read; pendings.destroy → pendings-delete. Un segmento que no está
    // aquí (ej. supply-periods.consolidation) pasa sin verificación: la pantalla debe autorizar con su Policy.
    public const ROUTE_ACTION_MAP = [
        'index' => 'read',
        'show' => 'read',
        'create' => 'create',
        'store' => 'create',
        'edit' => 'update',
        'update' => 'update',
        'destroy' => 'delete',
        'toggle' => 'toggle',
        'process' => 'process',
        'reverse' => 'reverse',
    ];

    /**
     * Áreas del menú que agrupan los módulos en la matriz de permisos de Roles (mismos nombres
     * del sidebar). Todo módulo de MODULES va en un solo grupo: RolePermissionsTest lo verifica.
     * RoleSeeder también los usa para dar permisos por área (ej. "Analista de servicio farmacéutico" recibe
     * todos los permisos del grupo Farmacia): mover un módulo de grupo cambia esos roles en la próxima siembra.
     */
    public const GROUPS = [
        'Usuarios' => ['users', 'roles'],
        'Utilidades' => ['service-points', 'characteristics', 'processes'],
        'Configuración' => ['process-substitutions', 'company-settings', 'geographic-locations', 'economic-activities', 'holidays'],
        'Compras' => ['products', 'commercial-providers'],
        'Farmacia' => ['stock-outs', 'pendings', 'inventory-balances', 'new-products'],
        'Administrativo' => ['administrative-providers', 'provider-evaluation-criteria', 'provider-reevaluations', 'supply-articles', 'kardex', 'price-lists', 'supply-periods', 'purchase-orders'],
        'Talento Humano' => ['employees', 'employee-contracts', 'employee-evaluations', 'evaluation-levels', 'hr-characteristics'],
        'Ventas' => ['customers'],
    ];

    /**
     * Módulos agrupados por área con su nombre, en el orden de GROUPS. Un módulo que aún no
     * tenga grupo aparece en "Otros" para que nunca quede fuera de la matriz.
     * Ej.: ['Usuarios' => ['users' => 'Usuarios', 'roles' => 'Roles'], 'Utilidades' => [...], ...].
     * Un slug de GROUPS que no exista en MODULES provoca error (índice indefinido): ambos deben coincidir.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedModules(): array
    {
        $grouped = [];

        foreach (self::GROUPS as $group => $modules) {
            foreach ($modules as $module) {
                $grouped[$group][$module] = self::MODULES[$module];
            }
        }

        $ungrouped = array_diff_key(self::MODULES, array_flip(array_merge(...array_values(self::GROUPS))));

        if ($ungrouped !== []) {
            $grouped['Otros'] = $ungrouped;
        }

        return $grouped;
    }

    /** Nombre del permiso de Spatie: permissionName('stock-outs', 'toggle') = "stock-outs-toggle". */
    public static function permissionName(string $module, string $action): string
    {
        return "{$module}-{$action}";
    }

    /**
     * Los 8 permisos de un módulo en el orden de ACTIONS: allForModule('kardex') =
     * ['kardex-read', 'kardex-create', …, 'kardex-import'].
     *
     * @return list<string>
     */
    public static function allForModule(string $module): array
    {
        return array_map(
            fn (string $action) => self::permissionName($module, $action),
            array_keys(self::ACTIONS)
        );
    }
}

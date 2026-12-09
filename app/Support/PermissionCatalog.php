<?php

namespace App\Support;

final class PermissionCatalog
{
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

    // Agrega aquí cada módulo nuevo del sistema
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
    ];

    // íconos por acción, mismo criterio que ya tenías en la vista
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

    // íconos por módulo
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
    ];

    //  traduce el último segmento del nombre de ruta a una acción del catálogo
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
     */
    public const GROUPS = [
        'Usuarios' => ['users', 'roles'],
        'Utilidades' => ['service-points', 'characteristics', 'processes'],
        'Configuración' => ['process-substitutions', 'company-settings', 'geographic-locations', 'economic-activities', 'holidays'],
        'Compras' => ['products', 'commercial-providers'],
        'Farmacia' => ['stock-outs', 'pendings', 'inventory-balances', 'new-products'],
        'Administrativo' => ['administrative-providers', 'provider-evaluation-criteria', 'provider-reevaluations', 'supply-articles', 'kardex', 'price-lists', 'supply-periods', 'purchase-orders'],
        'Talento Humano' => ['hr-characteristics'],
    ];

    /**
     * Módulos agrupados por área con su nombre, en el orden de GROUPS. Un módulo que aún no
     * tenga grupo aparece en "Otros" para que nunca quede fuera de la matriz.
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

    public static function permissionName(string $module, string $action): string
    {
        return "{$module}-{$action}";
    }

    /** @return list<string> */
    public static function allForModule(string $module): array
    {
        return array_map(
            fn (string $action) => self::permissionName($module, $action),
            array_keys(self::ACTIONS)
        );
    }
}

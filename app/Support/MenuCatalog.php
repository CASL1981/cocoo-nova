<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Characteristic;
use App\Models\Process;
use App\Models\ProcessSubstitution;
use App\Models\Role;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Modules\Administrative\App\Models\Requisition;
use Modules\Pharmacy\App\Models\InventoryBalance;
use Modules\Pharmacy\App\Models\NewProduct;
use Modules\Pharmacy\App\Models\Pending;
use Modules\Pharmacy\App\Models\PendingItem;
use Modules\Pharmacy\App\Models\StockOut;
use Modules\Shopping\App\Models\Product;

/**
 * Catálogo de pantallas para el buscador de menús de la barra superior (F2 o Ctrl+K).
 *
 * Fuente única de lo que el buscador encuentra. Los menús del navbar y del sidebar siguen escritos
 * a mano: tests/Feature/MenuCatalogTest.php falla si un enlace de esos menús no está aquí, para que
 * ninguna pantalla nueva quede por fuera del buscador.
 *
 * Cada entrada: 'label' (nombre en el menú), 'path' (ruta de menús para ubicarla), 'route', 'icon'
 * (Bootstrap Icons), 'can' (la misma condición del @can del menú: [habilidad, modelo] o nombre de
 * permiso; null = todo usuario autenticado) y 'keywords' (sinónimos que también la encuentran).
 * La clave de cada entrada es el identificador estable que guardan los accesos directos de Inicio
 * (users.dashboard_shortcuts, DashboardShortcuts::DEFAULT_KEYS): renombrarla hace que ese acceso desaparezca.
 * El orden de ITEMS es el orden base en que se entregan al buscador y a la lista de accesos disponibles.
 */
final class MenuCatalog
{
    /** @var array<string, array{label: string, path: list<string>, route: string, icon: string, can: array{0: string, 1: class-string}|string|null, keywords: list<string>}> */
    public const ITEMS = [
        'dashboard' => [
            'label' => 'Inicio', 'path' => [], 'route' => 'dashboard', 'icon' => 'bi-house',
            'can' => null, 'keywords' => ['dashboard', 'tablero', 'principal'],
        ],
        'indicators-administrative' => [
            'label' => 'Indicadores Administrativo', 'path' => ['Home', 'Indicadores'], 'route' => 'indicators.administrative', 'icon' => 'bi-briefcase',
            'can' => 'view-administrative-indicators', 'keywords' => ['kpi', 'tablero', 'requisiciones', 'órdenes de compra', 'kardex', 'proveedores administrativos'],
        ],
        'indicators-purchasing' => [
            'label' => 'Indicadores Compras', 'path' => ['Home', 'Indicadores'], 'route' => 'indicators.purchasing', 'icon' => 'bi-cart3',
            'can' => 'view-purchasing-indicators', 'keywords' => ['kpi', 'tablero', 'proveedores comerciales', 'laboratorios', 'segmentos'],
        ],
        'indicators-pharmacy' => [
            'label' => 'Indicadores Farmacia', 'path' => ['Home', 'Indicadores'], 'route' => 'indicators.pharmacy', 'icon' => 'bi-capsule',
            'can' => 'view-pharmacy-indicators', 'keywords' => ['kpi', 'tablero', 'pendientes', 'envíos', 'agotados', 'productos nuevos'],
        ],
        'indicators-human-resources' => [
            'label' => 'Indicadores Talento Humano', 'path' => ['Home', 'Indicadores'], 'route' => 'indicators.human-resources', 'icon' => 'bi-people',
            'can' => 'view-hr-indicators', 'keywords' => ['kpi', 'tablero', 'empleados', 'rotación', 'contratos', 'evaluaciones', 'cumpleaños', 'planta'],
        ],
        'profile' => [
            'label' => 'Perfil', 'path' => ['Mi cuenta'], 'route' => 'profile.edit', 'icon' => 'bi-person-circle',
            'can' => null, 'keywords' => ['foto', 'nombre', 'sede preferida'],
        ],
        'shortcuts' => [
            'label' => 'Accesos directos', 'path' => ['Mi cuenta'], 'route' => 'shortcuts.edit', 'icon' => 'bi-grid-3x3-gap',
            'can' => null, 'keywords' => ['inicio', 'tablero', 'personalizar', 'atajos', 'favoritos'],
        ],
        'mail-notifications' => [
            'label' => 'Notificaciones por correo', 'path' => ['Mi cuenta'], 'route' => 'notifications.edit', 'icon' => 'bi-envelope',
            'can' => null, 'keywords' => ['correo', 'email', 'avisos', 'alertas', 'notificaciones'],
        ],
        'security' => [
            'label' => 'Seguridad', 'path' => ['Mi cuenta'], 'route' => 'security.edit', 'icon' => 'bi-shield-lock',
            'can' => null, 'keywords' => ['contraseña', 'clave', 'dos factores'],
        ],
        'guide' => [
            'label' => 'Guía de usuario', 'path' => ['Ayuda'], 'route' => 'guide.index', 'icon' => 'bi-question-circle',
            'can' => null, 'keywords' => ['ayuda', 'manual', 'instructivo'],
        ],
        'signatures-verify' => [
            'label' => 'Verificar firma electrónica', 'path' => ['Ayuda'], 'route' => 'signatures.verify', 'icon' => 'bi-patch-check',
            'can' => null, 'keywords' => ['código', 'firma', 'validar', 'pdf'],
        ],
        'users' => [
            'label' => 'Usuarios', 'path' => ['Usuarios'], 'route' => 'users.index', 'icon' => 'bi-people',
            'can' => ['viewAny', User::class], 'keywords' => ['listado', 'cuentas'],
        ],
        'roles' => [
            'label' => 'Roles y permisos', 'path' => ['Usuarios'], 'route' => 'roles.index', 'icon' => 'bi-person-badge',
            'can' => ['viewAny', Role::class], 'keywords' => ['perfiles', 'accesos'],
        ],
        'service-points' => [
            'label' => 'Centro de costos', 'path' => ['Utilidades'], 'route' => 'service-points.index', 'icon' => 'bi-shop',
            'can' => ['viewAny', ServicePoint::class], 'keywords' => ['sedes', 'farmacias', 'puntos de servicio'],
        ],
        'characteristics' => [
            'label' => 'Características', 'path' => ['Utilidades'], 'route' => 'characteristics.index', 'icon' => 'bi-list-check',
            'can' => ['viewAny', Characteristic::class], 'keywords' => ['listas', 'opciones', 'catálogos'],
        ],
        'processes' => [
            'label' => 'Procesos', 'path' => ['Utilidades'], 'route' => 'processes.index', 'icon' => 'bi-diagram-3',
            'can' => ['viewAny', Process::class], 'keywords' => ['director', 'áreas'],
        ],
        'process-substitutions' => [
            'label' => 'Reemplazo de director', 'path' => ['Configuración', 'Datos generales'], 'route' => 'process-substitutions.index',
            'icon' => 'bi-arrow-left-right', 'can' => ['viewAny', ProcessSubstitution::class], 'keywords' => ['vacaciones', 'encargo'],
        ],
        'business-rules' => [
            'label' => 'Reglas de negocio', 'path' => ['Configuración'], 'route' => 'business-rules.index',
            'icon' => 'bi-sliders', 'can' => 'view-business-rules', 'keywords' => ['parámetros', 'aprobadores', 'verificadores', 'fo-300-01', 'permisos', 'configuración'],
        ],
        'company-settings' => [
            'label' => 'Datos de la empresa', 'path' => ['Configuración', 'Datos generales'], 'route' => 'company-settings.index',
            'icon' => 'bi-building-gear', 'can' => 'company-settings-read', 'keywords' => ['configuración', 'smmlv', 'cumplimiento'],
        ],
        'geographic-locations' => [
            'label' => 'Ubicación geográfica', 'path' => ['Configuración', 'Datos generales'], 'route' => 'geographic-locations.index',
            'icon' => 'bi-geo-alt', 'can' => 'geographic-locations-read', 'keywords' => ['países', 'departamentos', 'ciudades', 'municipios'],
        ],
        'economic-activities' => [
            'label' => 'Actividades económicas (CIIU)', 'path' => ['Configuración', 'Datos generales'], 'route' => 'economic-activities.index',
            'icon' => 'bi-briefcase', 'can' => 'economic-activities-read', 'keywords' => ['ciiu', 'dian', 'actividad económica', 'proveedores'],
        ],
        'holidays' => [
            'label' => 'Festivos', 'path' => ['Configuración', 'Datos generales'], 'route' => 'holidays.index',
            'icon' => 'bi-calendar-event', 'can' => 'holidays-read', 'keywords' => ['días hábiles', 'calendario', 'feriados', 'ley emiliani'],
        ],
        'products' => [
            'label' => 'Productos', 'path' => ['Compras'], 'route' => 'products.index', 'icon' => 'bi-box-seam',
            'can' => ['viewAny', Product::class], 'keywords' => ['medicamentos', 'ítems', 'catálogo'],
        ],
        'commercial-providers' => [
            'label' => 'Proveedores', 'path' => ['Compras'], 'route' => 'commercial-providers.index', 'icon' => 'bi-truck',
            'can' => 'commercial-providers-read', 'keywords' => ['comerciales', 'fo-300-01', 'terceros'],
        ],
        'stock-outs' => [
            'label' => 'Agotados', 'path' => ['Farmacia'], 'route' => 'stock-outs.index', 'icon' => 'bi-exclamation-octagon',
            'can' => ['viewAny', StockOut::class], 'keywords' => ['circulares', 'desabastecidos'],
        ],
        'pendings' => [
            'label' => 'Pendientes', 'path' => ['Farmacia'], 'route' => 'pendings.index', 'icon' => 'bi-hourglass-split',
            'can' => ['viewAny', Pending::class], 'keywords' => ['pedidos', 'requisiciones', 'solicitudes'],
        ],
        'new-products' => [
            'label' => 'Solicitudes', 'path' => ['Farmacia', 'Productos nuevos'], 'route' => 'new-products.index', 'icon' => 'bi-plus-square',
            'can' => ['viewAny', NewProduct::class], 'keywords' => ['sin codificar'],
        ],
        'new-products-management' => [
            'label' => 'Gestión', 'path' => ['Farmacia', 'Productos nuevos'], 'route' => 'new-products.management', 'icon' => 'bi-ui-checks',
            'can' => ['manage', NewProduct::class], 'keywords' => ['asignar', 'sin codificar'],
        ],
        'inventory-balances' => [
            'label' => 'Inventario disponible', 'path' => ['Farmacia', 'Gestión'], 'route' => 'inventory-balances.index', 'icon' => 'bi-boxes',
            'can' => ['viewAny', InventoryBalance::class], 'keywords' => ['saldos', 'existencias', 'stock'],
        ],
        'inventory-balances-assignment' => [
            'label' => 'Asignación de stock', 'path' => ['Farmacia', 'Gestión'], 'route' => 'inventory-balances.assignment', 'icon' => 'bi-box-arrow-right',
            'can' => ['viewAny', InventoryBalance::class], 'keywords' => ['enviar', 'despacho'],
        ],
        'inventory-balances-transfer-documents' => [
            'label' => 'Asignación de TB', 'path' => ['Farmacia', 'Gestión'], 'route' => 'inventory-balances.transfer-documents', 'icon' => 'bi-file-earmark-text',
            'can' => ['viewAny', InventoryBalance::class], 'keywords' => ['traslado', 'documento'],
        ],
        'pending-items' => [
            'label' => 'Consulta de ítems', 'path' => ['Farmacia', 'Gestión'], 'route' => 'pendings.items', 'icon' => 'bi-search',
            'can' => ['viewAny', PendingItem::class], 'keywords' => ['pendientes', 'corregir enviado'],
        ],
        'inventory-balances-consolidation' => [
            'label' => 'Consolidado de pendientes', 'path' => ['Farmacia'], 'route' => 'inventory-balances.consolidation', 'icon' => 'bi-table',
            'can' => ['viewAny', InventoryBalance::class], 'keywords' => ['resumen', 'sedes'],
        ],
        'administrative-providers' => [
            'label' => 'Proveedores', 'path' => ['Administrativo'], 'route' => 'administrative-providers.index', 'icon' => 'bi-truck',
            'can' => 'administrative-providers-read', 'keywords' => ['administrativos', 'fo-300-01', 'terceros', 'básicos'],
        ],
        'provider-evaluation-criteria' => [
            'label' => 'Criterios de evaluación', 'path' => ['Administrativo', 'Evaluación de proveedores'], 'route' => 'provider-evaluation-criteria.index',
            'icon' => 'bi-clipboard-data', 'can' => 'provider-evaluation-criteria-read',
            'keywords' => ['fo-400-37', 'proveedores', 'impacto', 'bienes', 'servicios', 'seguimiento', 'reevaluación'],
        ],
        'provider-reevaluation-criteria' => [
            'label' => 'Criterios de reevaluación', 'path' => ['Administrativo', 'Evaluación de proveedores'], 'route' => 'provider-evaluation-criteria.reevaluation',
            'icon' => 'bi-sliders', 'can' => 'provider-evaluation-criteria-read',
            'keywords' => ['fo-400-38', 'pesos', 'parámetros', 'desempeño', 'proveedores'],
        ],
        'provider-reevaluations' => [
            'label' => 'Reevaluaciones', 'path' => ['Administrativo', 'Evaluación de proveedores'], 'route' => 'provider-reevaluations.index',
            'icon' => 'bi-clipboard-check', 'can' => 'provider-reevaluations-read',
            'keywords' => ['fo-400-38', 'reevaluación', 'calificación', 'desempeño', 'impacto alto', 'proveedores'],
        ],
        'supply-articles' => [
            'label' => 'Artículos', 'path' => ['Administrativo'], 'route' => 'supply-articles.index', 'icon' => 'bi-basket',
            'can' => 'supply-articles-read', 'keywords' => ['aseo', 'papelería', 'cafetería', 'suministros', 'requisiciones'],
        ],
        'kardex' => [
            'label' => 'Kardex', 'path' => ['Administrativo'], 'route' => 'kardex.index', 'icon' => 'bi-journal-text',
            'can' => 'kardex-read', 'keywords' => ['inventario', 'existencias', 'saldos', 'entradas', 'salidas'],
        ],
        'price-lists' => [
            'label' => 'Listas de precios', 'path' => ['Administrativo'], 'route' => 'price-lists.index', 'icon' => 'bi-tags',
            'can' => 'price-lists-read', 'keywords' => ['precios', 'iva', 'proveedores', 'cotización', 'tarifas'],
        ],
        'my-requisitions' => [
            'label' => 'Mis requisiciones', 'path' => ['Administrativo'], 'route' => 'my-requisitions.index', 'icon' => 'bi-cart3',
            'can' => ['createOwn', Requisition::class], 'keywords' => ['pedido', 'papelería', 'aseo', 'cafetería', 'suministros', 'solicitar'],
        ],
        'requisition-reviews' => [
            'label' => 'Revisar requisiciones', 'path' => ['Administrativo'], 'route' => 'requisition-reviews.index', 'icon' => 'bi-clipboard-check',
            'can' => 'review-requisitions', 'keywords' => ['aprobar', 'director', 'ajustar', 'rechazar', 'revisión'],
        ],
        'supply-periods' => [
            'label' => 'Períodos', 'path' => ['Administrativo'], 'route' => 'supply-periods.index', 'icon' => 'bi-calendar3',
            'can' => 'supply-periods-read', 'keywords' => ['corte', 'bimestre', 'mensual', 'parámetros', 'requisiciones'],
        ],
        'supply-requisitions' => [
            'label' => 'Requisiciones', 'path' => ['Administrativo'], 'route' => 'supply-periods.requisitions', 'icon' => 'bi-inboxes',
            'can' => 'supply-periods-read', 'keywords' => ['extraordinaria', 'enviadas', 'no enviadas', 'empleados', 'entregas', 'recibido'],
        ],
        'supply-consolidation' => [
            'label' => 'Consolidado de requisiciones', 'path' => ['Administrativo'], 'route' => 'supply-periods.consolidation', 'icon' => 'bi-table',
            'can' => 'supply-periods-read', 'keywords' => ['gestión', 'iniciar gestión', 'compras', 'inventario', 'entregas'],
        ],
        'purchase-orders' => [
            'label' => 'Órdenes de compra', 'path' => ['Administrativo'], 'route' => 'purchase-orders.index', 'icon' => 'bi-receipt',
            'can' => 'purchase-orders-read', 'keywords' => ['OC', 'FO-400-28', 'compras', 'proveedor', 'recepción', 'caja menor'],
        ],
        'supply-delivery-report' => [
            'label' => 'Entregas de requisiciones por período', 'path' => ['Reportes', 'Administrativo'], 'route' => 'supply-periods.delivery-report',
            'icon' => 'bi-bar-chart-line', 'can' => 'supply-periods-read',
            'keywords' => ['reporte', 'consulta', 'recibido', 'sin confirmar', 'entregas', 'requisiciones', 'empleados'],
        ],
        'administrative-provider-report' => [
            'label' => 'Proveedores administrativos: información completa', 'path' => ['Reportes', 'Administrativo'],
            'route' => 'administrative-providers.report', 'icon' => 'bi-table', 'can' => 'administrative-providers-read',
            'keywords' => ['reporte', 'proveedores', 'consulta', 'excel', 'contactos', 'accionistas', 'fo-300-01'],
        ],
        'commercial-provider-report' => [
            'label' => 'Proveedores comerciales: información completa', 'path' => ['Reportes', 'Compras'],
            'route' => 'commercial-providers.report', 'icon' => 'bi-table', 'can' => 'commercial-providers-read',
            'keywords' => ['reporte', 'proveedores', 'consulta', 'excel', 'contactos', 'accionistas', 'fo-300-01', 'laboratorios'],
        ],
        'provider-pep-report' => [
            'label' => 'Terceros PEP', 'path' => ['Reportes', 'Cumplimiento'], 'route' => 'provider-reports.pep',
            'icon' => 'bi-shield-exclamation', 'can' => 'view-provider-pep-report',
            'keywords' => ['pep', 'personas expuestas', 'políticamente', 'cumplimiento', 'sagrilaft', 'reporte'],
        ],
        'employees' => [
            'label' => 'Empleados', 'path' => ['Talento Humano'], 'route' => 'employees.index', 'icon' => 'bi-people',
            'can' => 'employees-read', 'keywords' => ['empleado', 'trabajador', 'colaborador', 'personal', 'hoja de vida', 'talento humano'],
        ],
        'employee-contracts' => [
            'label' => 'Contratos', 'path' => ['Talento Humano'], 'route' => 'employee-contracts.index', 'icon' => 'bi-file-earmark-text',
            'can' => 'employee-contracts-read', 'keywords' => ['contrato', 'contratación', 'término fijo', 'indefinido', 'obra o labor', 'retiro'],
        ],
        'evaluation-levels' => [
            'label' => 'Niveles de evaluación', 'path' => ['Talento Humano'], 'route' => 'evaluation-levels.index', 'icon' => 'bi-sliders',
            'can' => 'evaluation-levels-read', 'keywords' => ['evaluación', 'desempeño', 'interpretación', 'calificación', 'rangos'],
        ],
        'hr-characteristics' => [
            'label' => 'Características', 'path' => ['Talento Humano'], 'route' => 'hr-characteristics.index', 'icon' => 'bi-person-vcard',
            'can' => 'hr-characteristics-read', 'keywords' => ['cargos', 'organigrama'],
        ],
        'customers' => [
            'label' => 'Clientes', 'path' => ['Ventas'], 'route' => 'customers.index', 'icon' => 'bi-person-lines-fill',
            'can' => 'customers-read', 'keywords' => ['cliente', 'vinculación', 'actualización', 'FO-300-14', 'FO-300-36', 'asociado', 'ventas'],
        ],
    ];

    /**
     * Pantallas que el usuario puede abrir, listas para el buscador del navbar. Se filtran en el
     * servidor con la misma regla del menú: nunca llega al navegador una pantalla no autorizada.
     * Regla de 'can': null = visible para todos; [habilidad, Modelo::class] = Policy (ej. viewAny de User);
     * texto = permiso o Gate (ej. 'kardex-read', 'review-requisitions'). También se omiten las entradas cuya
     * ruta no está registrada (módulo deshabilitado en modules_statuses.json). La 'route' se convierte en
     * 'url' absoluta. También alimenta DashboardShortcuts.
     *
     * @return list<array{key: string, label: string, path: list<string>, url: string, icon: string, keywords: list<string>}>
     */
    public static function visibleTo(User $user): array
    {
        $gate = Gate::forUser($user);
        $items = [];

        foreach (self::ITEMS as $key => $item) {
            $can = $item['can'];
            $allowed = match (true) {
                $can === null => true,
                is_array($can) => $gate->allows($can[0], $can[1]),
                default => $gate->allows($can),
            };

            if (! $allowed || ! Route::has($item['route'])) {
                continue;
            }

            $items[] = [
                'key' => $key,
                'label' => $item['label'],
                'path' => $item['path'],
                'url' => route($item['route']),
                'icon' => $item['icon'],
                'keywords' => $item['keywords'],
            ];
        }

        return $items;
    }
}

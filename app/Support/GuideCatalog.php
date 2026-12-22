<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Guía de usuario: fuente única de verdad de sus secciones y temas.
 *
 * Cada tema es un archivo Markdown en resources/guide/{sección}/{tema}.md con sus capturas en
 * resources/guide/images/{tema}/. Un tema solo se muestra a quien tenga alguno de los permisos de
 * `abilities` (vacío = todos los usuarios) y se abre desde el botón de ayuda de las pantallas
 * listadas en `routes`. Toda funcionalidad nueva o modificada debe actualizar su tema.
 */
final class GuideCatalog
{
    /**
     * Secciones en el orden en que aparecen en la guía (clave = carpeta de resources/guide).
     * Un módulo nuevo agrega aquí su sección.
     *
     * @var array<string, array{label: string, icon: string, description: string}>
     */
    public const SECTIONS = [
        'start' => [
            'label' => 'Primeros pasos',
            'icon' => 'bi-signpost-2',
            'description' => 'Ingreso, navegación y uso de los listados comunes a toda la aplicación.',
        ],
        'providers' => [
            'label' => 'Proveedores',
            'icon' => 'bi-truck',
            'description' => 'Registro, formato FO-300-01, aprobación y actualización anual.',
        ],
        'supplies' => [
            'label' => 'Suministros',
            'icon' => 'bi-basket',
            'description' => 'Artículos de aseo, papelería y cafetería que piden los empleados y kardex del inventario propio.',
        ],
        'reports' => [
            'label' => 'Reportes',
            'icon' => 'bi-bar-chart-line',
            'description' => 'Consultas personalizadas por módulo (menú Reportes de la barra superior).',
        ],
        'hr' => [
            'label' => 'Talento Humano',
            'icon' => 'bi-person-badge',
            'description' => 'Listas propias del área, como los cargos del organigrama.',
        ],
        'sales' => [
            'label' => 'Ventas',
            'icon' => 'bi-person-lines-fill',
            'description' => 'Clientes y su formato de vinculación y actualización (FO-300-14 y FO-300-36).',
        ],
        'admin' => [
            'label' => 'Administración',
            'icon' => 'bi-gear',
            'description' => 'Usuarios, roles y permisos, procesos y configuración de la empresa.',
        ],
    ];

    /**
     * Temas en el orden en que se leen. La primera coincidencia de `routes` es la que abre el botón de ayuda.
     * - abilities: permisos de PermissionCatalog o habilidades del Gate (ej. request-supplies); basta tener una.
     *   Vacío = todo usuario autenticado.
     * - routes: nombres de ruta cuyo botón "?" abre este tema; vacío = solo se llega desde el índice o un enlace.
     *
     * @var array<string, array{section: string, title: string, summary: string, abilities: list<string>, routes: list<string>}>
     */
    public const TOPICS = [
        'getting-started' => [
            'section' => 'start',
            'title' => 'Ingreso y navegación',
            'summary' => 'Cómo ingresar, cambiar la clave temporal, moverse por los menús, buscarlos con F2 y pedir ayuda.',
            'abilities' => [],
            'routes' => ['dashboard', 'password.force-change', 'profile.edit', 'shortcuts.edit', 'notifications.edit', 'guide.index'],
        ],
        'standard-lists' => [
            'section' => 'start',
            'title' => 'Cómo usar los listados',
            'summary' => 'Buscar, filtrar, ordenar, seleccionar registros, exportar y consultar la auditoría.',
            'abilities' => [],
            'routes' => [],
        ],
        'providers-overview' => [
            'section' => 'providers',
            'title' => 'Conceptos: proveedor básico y FO-300-01',
            'summary' => 'Tipos de proveedor, cuándo se exige el formato, estados, riesgo y actualización anual.',
            'abilities' => ['administrative-providers-read', 'commercial-providers-read'],
            'routes' => ['administrative-providers.index', 'commercial-providers.index'],
        ],
        'providers-basic' => [
            'section' => 'providers',
            'title' => 'Registrar un proveedor básico',
            'summary' => 'Registro y edición de proveedores administrativos con compras hasta el tope.',
            'abilities' => ['administrative-providers-read'],
            'routes' => [],
        ],
        'providers-form' => [
            'section' => 'providers',
            'title' => 'Diligenciar el FO-300-01',
            'summary' => 'Borrador del formato: datos, contactos, accionistas, PEP, anexos y envío a revisión.',
            'abilities' => ['administrative-providers-read', 'commercial-providers-read'],
            'routes' => ['administrative-providers.show', 'commercial-providers.show'],
        ],
        'providers-review' => [
            'section' => 'providers',
            'title' => 'Verificar, aprobar o rechazar',
            'summary' => 'Revisión del formato, oficial de cumplimiento, aprobación por proceso y PDF.',
            'abilities' => ['administrative-providers-read', 'commercial-providers-read'],
            'routes' => ['signatures.verify'],
        ],
        'providers-maintenance' => [
            'section' => 'providers',
            'title' => 'Actualización anual, vinculación y estado',
            'summary' => 'Actualizar el formato, vincular un proveedor a otro proceso y activarlo o inactivarlo.',
            'abilities' => ['administrative-providers-read', 'commercial-providers-read'],
            'routes' => [],
        ],
        'providers-portal' => [
            'section' => 'providers',
            'title' => 'Enlace para que el proveedor actualice y firme',
            'summary' => 'Enviar al proveedor el enlace de la actualización anual: código por correo, diligenciamiento y firma sin usuario.',
            'abilities' => ['administrative-providers-update', 'commercial-providers-update'],
            'routes' => [],
        ],
        'providers-evaluation-criteria' => [
            'section' => 'providers',
            'title' => 'Criterios de evaluación (FO-400-37)',
            'summary' => 'Bienes y servicios con el impacto del proveedor y su seguimiento; cada proveedor administrativo tiene uno.',
            'abilities' => ['provider-evaluation-criteria-read', 'administrative-providers-read'],
            'routes' => ['provider-evaluation-criteria.index'],
        ],
        'providers-reevaluations' => [
            'section' => 'providers',
            'title' => 'Reevaluación de proveedores (FO-400-38)',
            'summary' => 'Calificación anual del desempeño de los proveedores de impacto alto: criterios, pesos, resultado y soportes.',
            'abilities' => ['provider-reevaluations-read', 'provider-evaluation-criteria-read'],
            'routes' => ['provider-reevaluations.index', 'provider-reevaluations.show', 'provider-evaluation-criteria.reevaluation'],
        ],
        'supplies-articles' => [
            'section' => 'supplies',
            'title' => 'Artículos de aseo, papelería y cafetería',
            'summary' => 'Catálogo de artículos para las requisiciones: unidad, proveedor, inventario propio, foto e importación.',
            'abilities' => ['supply-articles-read'],
            'routes' => ['supply-articles.index'],
        ],
        'supplies-kardex' => [
            'section' => 'supplies',
            'title' => 'Kardex de inventario propio',
            'summary' => 'Existencias, entradas, salidas, ajustes, anulaciones y saldos iniciales de los artículos propios.',
            'abilities' => ['kardex-read'],
            'routes' => ['kardex.index', 'kardex.show'],
        ],
        'supplies-price-lists' => [
            'section' => 'supplies',
            'title' => 'Listas de precios',
            'summary' => 'Precios antes de IVA por proveedor: vigencias, precio vigente, duplicar la lista e importar precios.',
            'abilities' => ['price-lists-read'],
            'routes' => ['price-lists.index'],
        ],
        'supplies-requisitions' => [
            'section' => 'supplies',
            'title' => 'Mis requisiciones',
            'summary' => 'Pedir artículos de aseo, papelería y cafetería: una requisición por categoría, tope por mes, copiar la anterior y enviar.',
            // request-supplies = habilitado para pedir (Gate en AdministrativeServiceProvider).
            'abilities' => ['request-supplies', 'supply-periods-read'],
            'routes' => ['my-requisitions.index', 'my-requisitions.show'],
        ],
        'supplies-reviews' => [
            'section' => 'supplies',
            'title' => 'Revisar requisiciones (directores)',
            'summary' => 'Aprobar, ajustar cantidades o rechazar las requisiciones de tu proceso antes del plazo de revisión.',
            // review-requisitions = director o reemplazo vigente de algún proceso (Gate en AdministrativeServiceProvider).
            'abilities' => ['review-requisitions'],
            'routes' => ['requisition-reviews.index', 'requisition-reviews.show'],
        ],
        'supplies-periods' => [
            'section' => 'supplies',
            'title' => 'Períodos y requisiciones (Administrativa)',
            'summary' => 'Generar períodos, parámetros del proceso, extraordinarias, prórrogas de la revisión, aprobar por vencimiento y devolver a borrador.',
            'abilities' => ['supply-periods-read'],
            'routes' => ['supply-periods.index', 'supply-periods.requisitions'],
        ],
        'supplies-purchase-orders' => [
            'section' => 'supplies',
            'title' => 'Órdenes de compra',
            'summary' => 'Generar las órdenes desde el consolidado, revisarlas, aprobarlas, enviarlas al proveedor y registrar lo que llega.',
            'abilities' => ['purchase-orders-read'],
            'routes' => ['purchase-orders.index', 'purchase-orders.show'],
        ],
        'supplies-deliveries' => [
            'section' => 'supplies',
            'title' => 'Consolidado y entregas (Administrativa)',
            'summary' => 'Consolidado por período y categoría, iniciar la gestión, registrar entregas y el recibido por el empleado.',
            'abilities' => ['supply-periods-read'],
            'routes' => ['supply-periods.consolidation'],
        ],
        'reports-requisition-deliveries' => [
            'section' => 'reports',
            'title' => 'Entregas de requisiciones por período',
            'summary' => 'Quién ya recibió el envío de su requisición, quién no ha confirmado el recibido y quién no la hizo.',
            'abilities' => ['supply-periods-read'],
            'routes' => ['supply-periods.delivery-report'],
        ],
        'reports-providers' => [
            'section' => 'reports',
            'title' => 'Proveedores: información completa',
            'summary' => 'Todos los datos del FO-300-01 de los proveedores administrativos o comerciales en una tabla con filtros y Excel.',
            'abilities' => ['administrative-providers-read', 'commercial-providers-read'],
            'routes' => ['administrative-providers.report', 'commercial-providers.report'],
        ],
        'reports-provider-pep' => [
            'section' => 'reports',
            'title' => 'Terceros PEP',
            'summary' => 'Proveedores PEP, personas PEP relacionadas y familiares PEP, para el oficial de cumplimiento y quienes verifican.',
            'abilities' => ['view-provider-pep-report'],
            'routes' => ['provider-reports.pep'],
        ],
        'start-indicators' => [
            'section' => 'start',
            'title' => 'Indicadores por proceso',
            'summary' => 'Pantallas de indicadores de Administrativo, Compras, Farmacia y Talento Humano: período, comparativo, gráficos y listas de acción.',
            'abilities' => ['view-administrative-indicators', 'view-purchasing-indicators', 'view-pharmacy-indicators', 'view-hr-indicators'],
            'routes' => ['indicators.administrative', 'indicators.purchasing', 'indicators.pharmacy', 'indicators.human-resources'],
        ],
        'hr-employees' => [
            'section' => 'hr',
            'title' => 'Empleados',
            'summary' => 'Registrar empleados con su cargo y sede, importarlos desde Excel e inactivarlos.',
            'abilities' => ['employees-read'],
            'routes' => ['employees.index'],
        ],
        'hr-employee-resume' => [
            'section' => 'hr',
            'title' => 'Hoja de vida del empleado',
            'summary' => 'Grupo familiar, experiencia laboral, información académica y datos demográficos de cada empleado.',
            'abilities' => ['employees-read'],
            'routes' => ['employees.show'],
        ],
        'hr-contracts' => [
            'section' => 'hr',
            'title' => 'Contratos de trabajo',
            'summary' => 'Crear el contrato de un empleado, descargar su PDF, registrar su seguridad social y novedades, la novedad de ingreso, y terminarlo o reabrirlo.',
            'abilities' => ['employee-contracts-read'],
            'routes' => ['employee-contracts.index', 'employee-contracts.show'],
        ],
        'hr-evaluation-levels' => [
            'section' => 'hr',
            'title' => 'Niveles de evaluación',
            'summary' => 'Definir cómo se interpreta el resultado de las evaluaciones de desempeño: nombre, rango y color de cada nivel.',
            'abilities' => ['evaluation-levels-read'],
            'routes' => ['evaluation-levels.index'],
        ],
        'hr-characteristics' => [
            'section' => 'hr',
            'title' => 'Características y cargos',
            'summary' => 'Listas de Talento Humano y los cargos del organigrama con su proceso y jefe inmediato.',
            'abilities' => ['hr-characteristics-read'],
            'routes' => ['hr-characteristics.index'],
        ],
        'sales-customers' => [
            'section' => 'sales',
            'title' => 'Clientes',
            'summary' => 'Registrar un cliente con su formato de vinculación (persona natural o jurídica), el espacio reservado de la empresa, accionistas, familiares PEP y anexos; verificarlo, aprobarlo (Comercial, Gerencia o Consejo por acta), actualizarlo cada año y descargar su PDF.',
            'abilities' => ['customers-read'],
            'routes' => ['customers.index', 'customers.show'],
        ],
        'sales-customers-portal' => [
            'section' => 'sales',
            'title' => 'Enlace para que el cliente diligencie y firme',
            'summary' => 'Enviar al cliente, uno por uno o a varios, el enlace de su formato de vinculación: código por correo, diligenciamiento, anexos y firma sin usuario.',
            'abilities' => ['customers-update'],
            'routes' => [],
        ],
        'admin-users' => [
            'section' => 'admin',
            'title' => 'Usuarios',
            'summary' => 'Crear usuarios, asignar rol y sede, clave temporal y activar o inactivar.',
            'abilities' => ['users-read'],
            'routes' => ['users.index'],
        ],
        'admin-roles' => [
            'section' => 'admin',
            'title' => 'Roles y permisos',
            'summary' => 'Crear roles y asignar las líneas de permisos de cada módulo.',
            'abilities' => ['roles-read'],
            'routes' => ['roles.index'],
        ],
        'admin-processes' => [
            'section' => 'admin',
            'title' => 'Procesos y reemplazos de director',
            'summary' => 'Directores de cada proceso y reemplazos temporales que aprueban en su nombre.',
            'abilities' => ['processes-read', 'process-substitutions-read'],
            'routes' => ['processes.index', 'process-substitutions.index'],
        ],
        'admin-catalogs' => [
            'section' => 'admin',
            'title' => 'Sedes y características',
            'summary' => 'Centros de costos y listas de opciones usadas en los formularios.',
            'abilities' => ['service-points-read', 'characteristics-read'],
            'routes' => ['service-points.index', 'characteristics.index'],
        ],
        'admin-geographic-locations' => [
            'section' => 'admin',
            'title' => 'Ubicación geográfica',
            'summary' => 'Países, departamentos y ciudades que ofrecen los formularios, en una sola tabla.',
            'abilities' => ['geographic-locations-read'],
            'routes' => ['geographic-locations.index'],
        ],
        'admin-economic-activities' => [
            'section' => 'admin',
            'title' => 'Actividades económicas (CIIU)',
            'summary' => 'Códigos CIIU de la DIAN que ofrece el FO-300-01: agregar, corregir, inactivar e importar.',
            'abilities' => ['economic-activities-read'],
            'routes' => ['economic-activities.index'],
        ],
        'admin-holidays' => [
            'section' => 'admin',
            'title' => 'Festivos y días hábiles',
            'summary' => 'Días no hábiles para los plazos: generar los festivos de Colombia, agregarlos, corregirlos e importarlos.',
            'abilities' => ['holidays-read'],
            'routes' => ['holidays.index'],
        ],
        'admin-company-settings' => [
            'section' => 'admin',
            'title' => 'Datos de la empresa',
            'summary' => 'Datos para formatos y PDF, SMMLV por año, tope del FO-300-01 y oficial de cumplimiento.',
            'abilities' => ['company-settings-read'],
            'routes' => ['company-settings.index'],
        ],
        'admin-business-rules' => [
            'section' => 'admin',
            'title' => 'Reglas de negocio',
            'summary' => 'Resumen de quién registra, verifica y aprueba el FO-300-01, requisiciones, órdenes de compra, días hábiles, accesos y alertas de configuración.',
            'abilities' => ['view-business-rules'],
            'routes' => ['business-rules.index'],
        ],
    ];

    /**
     * Indica si el usuario puede ver el tema (inexistente = no): abilities vacío o al menos una permitida.
     * También protege las capturas (GuideImageController).
     */
    public static function canView(User $user, string $slug): bool
    {
        $topic = self::TOPICS[$slug] ?? null;

        return $topic !== null && ($topic['abilities'] === [] || $user->canAny($topic['abilities']));
    }

    /**
     * Temas visibles para el usuario, agrupados por sección y en el orden del catálogo.
     * El retorno sigue el orden de SECTIONS (array_replace sobre las secciones vacías) y omite las secciones
     * sin temas visibles (array_intersect_key con lo agrupado). Ej.: un usuario sin permisos solo recibe
     * ['start' => ['getting-started' => …, 'standard-lists' => …]].
     *
     * @return array<string, array<string, array{section: string, title: string, summary: string, abilities: list<string>, routes: list<string>}>>
     */
    public static function visibleTo(User $user): array
    {
        $grouped = [];

        foreach (self::TOPICS as $slug => $topic) {
            if (self::canView($user, $slug)) {
                $grouped[$topic['section']][$slug] = $topic;
            }
        }

        return array_intersect_key(array_replace(array_fill_keys(array_keys(self::SECTIONS), []), $grouped), $grouped);
    }

    /**
     * Tema que explica la pantalla indicada (botón de ayuda), o null si no hay uno visible. Recorre TOPICS en
     * orden y devuelve el primero que lista la ruta y que el usuario puede ver; si el primero no le es visible
     * sigue con el siguiente que liste la misma ruta.
     */
    public static function forRoute(User $user, ?string $routeName): ?string
    {
        foreach (self::TOPICS as $slug => $topic) {
            if ($routeName !== null && in_array($routeName, $topic['routes'], true) && self::canView($user, $slug)) {
                return $slug;
            }
        }

        return null;
    }

    /** Ruta del archivo Markdown del tema. */
    public static function path(string $slug): string
    {
        return resource_path('guide/'.self::TOPICS[$slug]['section'].'/'.$slug.'.md');
    }

    /** Ruta de la carpeta de capturas del tema. */
    public static function imagesPath(string $slug): string
    {
        return resource_path('guide/images/'.$slug);
    }

    /** Markdown del tema; vacío si aún no se ha escrito. */
    public static function markdown(string $slug): string
    {
        $path = self::path($slug);

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    /**
     * HTML del tema. Convenciones del Markdown:
     * - Capturas: ![Descripción](images/{tema}/{archivo}.png); la descripción se muestra como pie de figura.
     * - Enlaces a otro tema: [texto](guide:{tema}).
     * - Notas: citas que empiezan con **Importante:**, **Consejo:** o **Regla:**.
     * El Markdown es del repositorio, aun así se descarta el HTML crudo y los enlaces inseguros.
     * Las capturas se sirven por la ruta guide.image (con control de permisos), nunca como archivo público.
     */
    public static function render(string $slug): string
    {
        $html = Str::markdown(self::markdown($slug), ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        $html = (string) preg_replace_callback('/href="guide:([a-z0-9-]+)"/', fn (array $m): string => 'href="'.route('guide.index', ['topic' => $m[1]]).'"', $html);

        // Captura sola en su párrafo → figura ampliable con pie.
        $html = (string) preg_replace_callback(
            '#<p><img src="images/([a-z0-9-]+/[a-z0-9-]+\.png)" alt="([^"]*)" /></p>#',
            fn (array $m): string => sprintf(
                '<figure class="guide-figure"><a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="%2$s" loading="lazy"></a><figcaption>%2$s</figcaption></figure>',
                route('guide.image', ['path' => $m[1]]),
                $m[2],
            ),
            $html,
        );

        // Notas destacadas según su etiqueta inicial.
        return (string) preg_replace_callback(
            '#<blockquote>\s*<p><strong>(Importante|Consejo|Regla):</strong>#u',
            fn (array $m): string => '<blockquote class="guide-note guide-note-'.Str::lower(Str::ascii($m[1])).'"><p><strong>'.$m[1].':</strong>',
            $html,
        );
    }

    /** Texto plano del tema, sin tildes y en minúsculas, para la búsqueda. */
    public static function searchableText(string $slug): string
    {
        $topic = self::TOPICS[$slug];

        return self::normalize($topic['title'].' '.$topic['summary'].' '.self::markdown($slug));
    }

    /** Normaliza un texto para comparar sin tildes ni mayúsculas. */
    public static function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}

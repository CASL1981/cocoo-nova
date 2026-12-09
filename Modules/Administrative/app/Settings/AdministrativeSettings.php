<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Parámetros del proceso de requisiciones (doc/especificacion-modulo-administrativo.md, sección 10).
 *
 * Los días se cuentan como hábiles con App\Support\BusinessDays. Se editan en Administrativo → Períodos →
 * Parámetros del proceso (UpdateAdministrativeSettings). Los valores iniciales no están aquí: los fijan las
 * migraciones de settings de Modules/Administrative/database/settings (grupo "administrative").
 */
final class AdministrativeSettings extends Settings
{
    // Meses de cada período: 1 (mensual), 2 (bimestral) o 3 (trimestral); valor inicial 2 (bimestral, el ciclo
    // usado desde abr-2023). Solo afecta a los períodos que se generen después del cambio: cada período guarda
    // sus meses y fechas.
    public int $period_months;

    // Día del mes anterior al período en que vence el plazo para enviar requisiciones (se corre al siguiente hábil);
    // los pedidos se reciben desde el día 1 de ese mes. Valor inicial 20. Ej.: período NOV–DIC 2026 → pedidos del
    // 01/10/2026 al 20/10/2026.
    public int $cutoff_day;

    // Días hábiles que tiene el director para revisar, contados después del corte. Valor inicial 2.
    public int $review_business_days;

    // Entregas por requisición: single (una entrega; faltantes "No entregado") o multiple. Valor inicial single.
    // No hay recibido automático (decisión del 2026-11-20): el empleado que no confirma no puede crear otra requisición.
    public string $delivery_mode;

    // Días hábiles desde la entrega a partir de los cuales una entrega sin recibido confirmado se resalta en el
    // reporte de entregas (solo alerta: no cambia el bloqueo de nuevas requisiciones). Valor inicial 5.
    public int $receipt_alert_business_days;

    // Cantidad de períodos anteriores usados para el promedio de consumo histórico de las alertas. Valor inicial 3.
    public int $consumption_periods;

    // Porcentaje sobre lo esperado desde el cual una línea genera alerta de consumo. Valor inicial 50.
    // Ej.: esperado 10 unidades y tolerancia 50 → alerta si se piden más de 10 × (1 + 50/100) = 15.
    public int $consumption_tolerance_percent;

    /**
     * Cargos que gestionan las requisiciones (ids de Talento Humano → Cargos): reciben los avisos dirigidos a
     * Administrativa si además tienen el permiso supply-periods-process. Vacío = todos los que tengan el permiso
     * (valor de la migración; RequisitionManagerSeeder siembra Director Administrativo, Auxiliar Administrativo y
     * Secretaria).
     *
     * @var list<int>
     */
    public array $manager_positions;

    // Órdenes de compra: prefijo del número (vacío = solo el número; valor inicial vacío), siguiente número del
    // consecutivo (continúa el del sistema anterior, sin reinicio anual; valor inicial 3283), cuándo se asigna
    // (create | approve; valor inicial create) y si Revisado/Aprobado usan firma electrónica (apagada por defecto,
    // decisión del 2026-11-24: encendida, Revisar y Aprobar piden la contraseña y el PDF lleva el sello; apagada,
    // se firman a mano).
    public string $purchase_order_prefix;

    public int $purchase_order_next_number;

    public string $purchase_order_number_on;

    public bool $purchase_order_electronic_signature;

    /** Grupo de spatie/laravel-settings donde se guardan estas claves (tabla settings, group = administrative). */
    public static function group(): string
    {
        return 'administrative';
    }

    /**
     * Ids de los cargos gestores convertidos a entero (por si el JSON guardado los trae como texto).
     *
     * @return list<int>
     */
    public function managerPositionIds(): array
    {
        return array_map('intval', $this->manager_positions);
    }

    /** Frecuencias permitidas: meses => etiqueta. */
    public const PERIOD_OPTIONS = [1 => 'Mensual', 2 => 'Bimestral', 3 => 'Trimestral'];

    /**
     * Momento en que la orden de compra recibe su número (AssignPurchaseOrderNumber): valor => etiqueta. Con
     * "approve" las órdenes en Borrador o Revisadas todavía no tienen número.
     */
    public const PURCHASE_ORDER_NUMBER_ON = ['create' => 'Al crear la orden', 'approve' => 'Al aprobar la orden'];

    /**
     * Modos de entrega: valor => etiqueta. single exige motivo para lo no entregado en esa única entrega;
     * multiple permite completar la requisición con varias entregas.
     */
    public const DELIVERY_MODES = ['single' => 'Una sola entrega (faltantes "No entregado")', 'multiple' => 'Varias entregas parciales'];
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Parámetros del proceso de requisiciones (doc/especificacion-modulo-administrativo.md, sección 10).
 *
 * Los días se cuentan como hábiles con App\Support\BusinessDays. Se editan en Administrativo → Períodos →
 * Parámetros del proceso (UpdateAdministrativeSettings); las claves de la orden de compra llegan en esa fase.
 */
final class AdministrativeSettings extends Settings
{
    // Meses de cada período: 1 (mensual), 2 (bimestral) o 3 (trimestral). Solo afecta a los períodos que
    // se generen después del cambio: cada período guarda sus meses y fechas.
    public int $period_months;

    // Día del mes anterior al período en que vence el plazo para enviar requisiciones (se corre al siguiente hábil);
    // los pedidos se reciben desde el día 1 de ese mes.
    public int $cutoff_day;

    // Días hábiles que tiene el director para revisar, contados después del corte.
    public int $review_business_days;

    // Entregas por requisición: single (una entrega; faltantes "No entregado") o multiple. No hay recibido
    // automático (decisión del 2026-11-20): el empleado que no confirma no puede crear otra requisición.
    public string $delivery_mode;

    // Días hábiles desde la entrega a partir de los cuales una entrega sin recibido confirmado se resalta en el
    // reporte de entregas (solo alerta: no cambia el bloqueo de nuevas requisiciones).
    public int $receipt_alert_business_days;

    // Períodos usados para el promedio de consumo histórico de las alertas.
    public int $consumption_periods;

    // Porcentaje sobre el promedio desde el cual una línea genera alerta de consumo.
    public int $consumption_tolerance_percent;

    /**
     * Cargos que gestionan las requisiciones (ids de Talento Humano → Cargos): reciben los avisos dirigidos a
     * Administrativa si además tienen el permiso supply-periods-process. Vacío = todos los que tengan el permiso.
     *
     * @var list<int>
     */
    public array $manager_positions;

    // Órdenes de compra: prefijo del número (vacío = solo el número), siguiente número del consecutivo (continúa
    // el del sistema anterior, sin reinicio anual), cuándo se asigna (create | approve) y si Revisado/Aprobado usan
    // firma electrónica (pendiente de implementar; hoy se firman a mano).
    public string $purchase_order_prefix;

    public int $purchase_order_next_number;

    public string $purchase_order_number_on;

    public bool $purchase_order_electronic_signature;

    public static function group(): string
    {
        return 'administrative';
    }

    /** @return list<int> */
    public function managerPositionIds(): array
    {
        return array_map('intval', $this->manager_positions);
    }

    /** Frecuencias permitidas: meses => etiqueta. */
    public const PERIOD_OPTIONS = [1 => 'Mensual', 2 => 'Bimestral', 3 => 'Trimestral'];

    /** Momento en que la orden de compra recibe su número: valor => etiqueta. */
    public const PURCHASE_ORDER_NUMBER_ON = ['create' => 'Al crear la orden', 'approve' => 'Al aprobar la orden'];

    /** Modos de entrega: valor => etiqueta. */
    public const DELIVERY_MODES = ['single' => 'Una sola entrega (faltantes "No entregado")', 'multiple' => 'Varias entregas parciales'];
}

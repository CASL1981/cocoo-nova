<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Parámetros del proceso de requisiciones con los valores acordados (especificación, sección 10).
 *
 * Crea el grupo "administrative" de spatie/laravel-settings (AdministrativeSettings, registrado en
 * config/settings.php). Después se editan en Administrativo → Períodos → Parámetros del proceso.
 * Etapa de desarrollo: toda clave nueva del grupo se agrega aquí, no en migraciones add_* (decisión del 2026-12-18).
 */
return new class extends SettingsMigration
{
    /** Crea cada clave con su valor inicial (ver el comentario de cada una). */
    public function up(): void
    {
        // Meses de cada período de requisiciones: 1 mensual, 2 bimestral (inicial) o 3 trimestral.
        // Solo afecta a los períodos que se generen después del cambio.
        $this->migrator->add('administrative.period_months', 2);
        // Día del mes ANTERIOR al período en que cierra la recepción de pedidos (si no es hábil, pasa al siguiente
        // hábil). Ej.: período NOV–DIC 2026 → pedidos del 01/10/2026 al 20/10/2026.
        $this->migrator->add('administrative.cutoff_day', 20);
        // Días hábiles para que el director revise las requisiciones (plazo de revisión del período).
        $this->migrator->add('administrative.review_business_days', 2);
        // single = una sola entrega por requisición (lo no entregado exige motivo); multiple = varias entregas parciales.
        $this->migrator->add('administrative.delivery_mode', 'single');
        // Períodos anteriores que alimentan el promedio de consumo histórico de las alertas.
        $this->migrator->add('administrative.consumption_periods', 3);
        // Margen sobre lo esperado antes de alertar. Alerta si pedido > esperado × (1 + 50/100).
        // Ej.: esperado 10 → alerta desde 16 unidades (más de 15).
        $this->migrator->add('administrative.consumption_tolerance_percent', 50);
        // Cargos (ids de Talento Humano → Cargos) que reciben los avisos de Administrativa; vacío = todos los
        // usuarios con supply-periods-process. Valores iniciales en RequisitionManagerSeeder.
        $this->migrator->add('administrative.manager_positions', []);
        // Días hábiles desde la entrega a partir de los cuales el reporte "Entregas de requisiciones por período"
        // resalta una entrega sin recibido confirmado (≥; 2026-11-23: las sedes lejanas tardan más). Solo resalta:
        // no cambia el bloqueo de nuevas requisiciones por recibido pendiente.
        $this->migrator->add('administrative.receipt_alert_business_days', 5);
        // Órdenes de compra (decisiones del 2026-11-20): solo el número, prefijo configurable (hoy vacío), el
        // consecutivo continúa el del sistema anterior (3283 = siguiente número de ese sistema) y no se reinicia
        // cada año; se asigna al crear ('create') o al aprobar ('approve').
        // Firma electrónica de Revisado/Aprobado: apagada por defecto (se firma a mano). Ya está implementada
        // (decisión del 2026-11-24) y se enciende en Parámetros del proceso: Revisar y Aprobar piden la contraseña
        // y el PDF lleva el sello.
        $this->migrator->add('administrative.purchase_order_prefix', '');
        $this->migrator->add('administrative.purchase_order_next_number', 3283);
        $this->migrator->add('administrative.purchase_order_number_on', 'create');
        $this->migrator->add('administrative.purchase_order_electronic_signature', false);
    }
};

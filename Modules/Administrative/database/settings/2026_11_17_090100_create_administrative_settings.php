<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Parámetros del proceso de requisiciones con los valores acordados (especificación, sección 10).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        // Meses de cada período de requisiciones: 1 mensual, 2 bimestral (inicial) o 3 trimestral.
        $this->migrator->add('administrative.period_months', 2);
        $this->migrator->add('administrative.cutoff_day', 20);
        $this->migrator->add('administrative.review_business_days', 2);
        $this->migrator->add('administrative.delivery_mode', 'single');
        $this->migrator->add('administrative.consumption_periods', 3);
        $this->migrator->add('administrative.consumption_tolerance_percent', 50);
        // Cargos (ids de Talento Humano → Cargos) que reciben los avisos de Administrativa; vacío = todos los
        // usuarios con supply-periods-process. Valores iniciales en RequisitionManagerSeeder.
        $this->migrator->add('administrative.manager_positions', []);
        // Órdenes de compra (decisiones del 2026-11-20): solo el número, prefijo configurable (hoy vacío), el
        // consecutivo continúa el del sistema anterior y no se reinicia cada año; se asigna al crear (o al aprobar).
        // La firma electrónica de Revisado/Aprobado queda para más adelante (hoy se firma a mano).
        $this->migrator->add('administrative.purchase_order_prefix', '');
        $this->migrator->add('administrative.purchase_order_next_number', 3283);
        $this->migrator->add('administrative.purchase_order_number_on', 'create');
        $this->migrator->add('administrative.purchase_order_electronic_signature', false);
    }
};

<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Días hábiles desde la entrega a partir de los cuales el reporte "Entregas de requisiciones por período" resalta
 * una entrega sin recibido confirmado (decisión del 2026-11-23: configurable, las sedes lejanas tardan más).
 */
return new class extends SettingsMigration
{
    /**
     * Crea administrative.receipt_alert_business_days con valor inicial 5. Solo resalta en el reporte; no cambia
     * el bloqueo de nuevas requisiciones por recibido pendiente.
     * Comparación ≥ (RequisitionDeliveryReport): con 5, una entrega sin confirmar se resalta desde que lleva
     * 5 días hábiles; con 4 todavía no.
     */
    public function up(): void
    {
        $this->migrator->add('administrative.receipt_alert_business_days', 5);
    }
};

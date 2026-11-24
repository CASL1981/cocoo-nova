<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * Días hábiles desde la entrega a partir de los cuales el reporte "Entregas de requisiciones por período" resalta
 * una entrega sin recibido confirmado (decisión del 2026-11-23: configurable, las sedes lejanas tardan más).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('administrative.receipt_alert_business_days', 5);
    }
};

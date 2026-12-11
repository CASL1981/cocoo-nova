<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Períodos de requisiciones (Administrativo → Períodos). Su duración (mensual, bimestral o trimestral)
 * la define AdministrativeSettings::period_months al generarlos; cada período guarda sus meses y fechas,
 * así un cambio de frecuencia no altera los períodos ya creados.
 */
return new class extends Migration
{
    /**
     * Crea administrative_periods. Si no se digitan, SavePeriod calcula las fechas por defecto:
     * opens_on = día 1 del mes anterior a starts_on; cutoff_on = día cutoff_day de ese mes (si no es hábil,
     * el siguiente hábil); review_deadline_on = review_business_days hábiles después del corte.
     * Ej.: NOV–DIC 2026 (starts_on 01/11/2026, months 2) → ends_on 31/12/2026, opens_on 01/10/2026,
     * cutoff_on 20/10/2026.
     *
     * starts_on es único: no puede haber dos períodos que empiecen el mismo día.
     */
    public function up(): void
    {
        Schema::create('administrative_periods', function (Blueprint $table): void {
            $table->comment('Períodos de requisiciones de aseo, papelería y cafetería.');
            $table->id()->comment('Identificador del período.');
            $table->string('name', 40)->comment('Nombre (ej. ENE 2026 o ENE–FEB 2026).');
            $table->unsignedTinyInteger('months')->comment('Meses que cubre: 1, 2 o 3 (multiplica el tope mensual de los artículos).');
            $table->date('starts_on')->unique()->comment('Primer día del período.');
            $table->date('ends_on')->comment('Último día del período (los períodos no se cruzan).');
            $table->date('opens_on')->comment('Desde cuándo se reciben requisiciones ordinarias: día 1 del mes anterior al inicio.');
            $table->date('cutoff_on')->comment('Fecha de corte: último día para enviar requisiciones ordinarias (en el mes anterior al inicio).');
            $table->date('review_deadline_on')->comment('Plazo del director para revisar las requisiciones.');
            $table->string('status', 20)->default('open')->comment('Estado: open, management (gestión iniciada) o closed.');
            $table->auditColumns();
        });
    }

    /** Elimina la tabla de períodos (antes deben eliminarse las requisiciones que la referencian). */
    public function down(): void
    {
        Schema::dropIfExists('administrative_periods');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Criterios de evaluación de proveedores (formato FO-400-37): bienes y servicios con su impacto y el
 * seguimiento que se les hace. Cada vinculación administrativa de un proveedor tiene un criterio.
 */
return new class extends Migration
{
    /**
     * Crea administrative_evaluation_criteria y agrega la llave foránea provider_linkages.evaluation_criterion_id.
     *
     * - description unique en la base: como los eliminados conservan su fila, la descripción de un criterio
     *   eliminado no se reutiliza (SaveEvaluationCriterion además la compara sin distinguir mayúsculas).
     * - impact guarda el valor del enum ProviderImpact; su puntaje (2/1/0) lo da score(), no se guarda.
     * - Llave con restrictOnDelete: un criterio asignado a una vinculación no se puede borrar físicamente.
     */
    public function up(): void
    {
        Schema::create('administrative_evaluation_criteria', function (Blueprint $table): void {
            $table->comment('Criterios de evaluación de proveedores (FO-400-37): bien o servicio, impacto y seguimiento y control.');
            $table->id()->comment('Identificador del criterio.');
            $table->string('supply_type', 20)->comment('Tipo de proveedor: good (bien) o service (servicio).');
            $table->string('description', 255)->unique()->comment('Descripción del bien o servicio; única (incluye eliminados).');
            $table->string('impact', 20)->comment('Impacto del proveedor: high (2), medium (1) o low (0).');
            $table->string('follow_up', 255)->comment('Seguimiento y control, desde la característica provider_follow_up_method.');
            $table->string('status', 20)->default('active')->index()->comment('Estado: active o inactive.');
            $table->auditColumns();
        });

        // La columna se crea con provider_linkages (app/); la llave foránea se agrega aquí porque la tabla de
        // criterios es del módulo y se crea después.
        Schema::table('provider_linkages', function (Blueprint $table): void {
            $table->foreign('evaluation_criterion_id', 'provider_linkages_evaluation_criterion_fk')
                ->references('id')->on('administrative_evaluation_criteria')->restrictOnDelete();
        });
    }

    /** Quita primero la llave foránea de provider_linkages (tabla de app/, que se conserva) y luego la tabla. */
    public function down(): void
    {
        Schema::table('provider_linkages', function (Blueprint $table): void {
            $table->dropForeign('provider_linkages_evaluation_criterion_fk');
        });

        Schema::dropIfExists('administrative_evaluation_criteria');
    }
};

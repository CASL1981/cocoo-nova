<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Años de actualización del FO-300-01 hechos en el sistema anterior (modelo ProviderLegacyUpdate).
 * ProviderSeeder registra aquí las fechas 2023-2025 de la hoja providers de DB.xlsx que no tienen versión
 * digital, y ProviderShow::years() las combina con las versiones para pintar las cajas por año.
 */
return new class extends Migration
{
    /**
     * Crea provider_legacy_updates. cascadeOnDelete: el año informativo no existe sin su proveedor.
     * (provider_id, year) único: un solo registro por proveedor y año, lo que hace idempotente la carga.
     * updated_on es opcional porque a veces solo se conoce el año.
     */
    public function up(): void
    {
        Schema::create('provider_legacy_updates', function (Blueprint $table): void {
            $table->id()->comment('Identificador.');
            $table->foreignId('provider_id')->comment('Proveedor que actualizó.')->constrained('providers')->cascadeOnDelete();
            $table->unsignedSmallInteger('year')->comment('Año de la actualización en el sistema anterior.');
            $table->date('updated_on')->nullable()->comment('Fecha de la actualización, si se conoce.');
            $table->auditColumns();

            $table->unique(['provider_id', 'year']);
            $table->comment('Actualizaciones del FO-300-01 hechas en el sistema anterior (solo la fecha, sin el formato digital). Se cargan con la carga inicial y se muestran como años informativos en el detalle del proveedor.');
        });
    }

    /**
     * Elimina la tabla de años del sistema anterior.
     */
    public function down(): void
    {
        Schema::dropIfExists('provider_legacy_updates');
    }
};

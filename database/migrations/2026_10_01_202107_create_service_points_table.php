<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sedes (centros de costos, C.U./C.C.) de la organización: Oficina Principal, farmacias y otras.
 *
 * La sede con code '1' (ServicePoint::HEADQUARTERS_CODE) es la Oficina Principal: en Farmacia abarca todas
 * las sedes y en Administrativo agrupa las órdenes de compra por ServicePointType::Headquarters.
 * Migración anterior a la regla de comentarios de columna (regla solo hacia adelante) y a auditColumns().
 */
return new class extends Migration
{
    /**
     * Crea service_points.
     *
     * - code y abbreviation únicos: el código identifica la sede en pendientes e importaciones y la
     *   abreviatura encabeza las columnas por sede de los reportes, así que no pueden repetirse.
     * - type por defecto 'other' (ServicePointType: headquarters, pharmacy, other).
     * - status por defecto 'active' (ServicePointStatus).
     * - softDeletes + userstamps + userstampSoftDeletes equivalen a lo que hoy hace auditColumns():
     *   deleted_at, created_by, updated_by y deleted_by.
     */
    public function up(): void
    {
        Schema::create('service_points', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('abbreviation', 20)->unique()->comment('Nombre abreviado de la sede; encabezado de columna en reportes (ej. consolidado de pendientes).');
            $table->string('type', 20)->default('other'); // headquarters | pharmacy | other
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            // minimum/maximum: umbrales de inventario que usará el módulo de Farmacia
            // más adelante para detectar "productos pendientes"; por ahora quedan null.
            $table->unsignedInteger('minimum')->nullable();
            $table->unsignedInteger('maximum')->nullable();
            $table->string('status', 20)->default('active');
            $table->softDeletes();        // deleted_at (Laravel)
            $table->userstamps();         // created_by, updated_by (paquete)
            $table->userstampSoftDeletes();
            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla de sedes.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_points');
    }
};

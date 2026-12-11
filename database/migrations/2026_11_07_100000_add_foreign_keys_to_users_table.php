<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Llaves foráneas de users. Las columnas se crean en create_users_table; las restricciones van aquí
 * porque sus tablas se crean después (roles, sedes, procesos y cargos de Talento Humano) y
 * processes.director_id apunta a users (dependencia circular).
 *
 * Es la única excepción a la regla de etapa de desarrollo "los cambios de columnas van en la migración
 * que crea la tabla": aquí no se agregan columnas, solo restricciones que no pueden declararse antes.
 * Su fecha (2026_11_07_100000) debe seguir siendo posterior a la de hr_characteristic_options
 * (Modules/HumanResources, 2026_11_07_080000), o la llave de position_id fallaría.
 */
return new class extends Migration
{
    /**
     * Agrega las llaves foráneas de users.
     *
     * - role_id, service_point_id, pending_service_point_id y process_id con nullOnDelete: si el rol, la
     *   sede o el proceso se borran físicamente, el usuario se conserva sin ese dato (el borrado normal es
     *   lógico y no dispara la acción). En pending_service_point_id null significa "ver todas las sedes".
     * - position_id con restrictOnDelete: un cargo asignado a usuarios no se puede borrar físicamente,
     *   porque el cargo se copia en las firmas y define verificadores y gestores.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('role_id')->references('id')->on('roles')->nullOnDelete();
            $table->foreign('service_point_id')->references('id')->on('service_points')->nullOnDelete();
            $table->foreign('pending_service_point_id')->references('id')->on('service_points')->nullOnDelete();
            $table->foreign('process_id')->references('id')->on('processes')->nullOnDelete();
            $table->foreign('position_id')->references('id')->on('hr_characteristic_options')->restrictOnDelete();
        });
    }

    /**
     * Quita las cinco llaves foráneas; las columnas siguen en users (las elimina create_users_table).
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['role_id']);
            $table->dropForeign(['service_point_id']);
            $table->dropForeign(['pending_service_point_id']);
            $table->dropForeign(['process_id']);
            $table->dropForeign(['position_id']);
        });
    }
};

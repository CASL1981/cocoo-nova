<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Llaves foráneas de users. Las columnas se crean en create_users_table; las restricciones van aquí
 * porque sus tablas se crean después (roles, sedes, procesos y cargos de Talento Humano) y
 * processes.director_id apunta a users (dependencia circular).
 */
return new class extends Migration
{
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

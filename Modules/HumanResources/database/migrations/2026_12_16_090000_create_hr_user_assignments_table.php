<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Titulares de cada usuario del sistema (decisión del 2026-12-16): un usuario con correo institucional pasa al
 * reemplazo cuando el empleado se retira. Como el historial (auditoría, requisiciones, aprobaciones) queda a nombre del
 * usuario, esta tabla dice qué empleado lo tenía en cada fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_user_assignments', function (Blueprint $table): void {
            $table->comment('Titulares de cada usuario del sistema: qué empleado tuvo el usuario y entre qué fechas.');
            $table->id()->comment('Identificador de la asignación.');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->comment('Usuario del sistema asignado.');
            $table->foreignId('employee_id')->constrained('hr_employees')->restrictOnDelete()->comment('Empleado titular del usuario.');
            $table->dateTime('started_at')->comment('Inicio de la titularidad (enlace o traspaso).');
            $table->dateTime('ended_at')->nullable()->comment('Fin de la titularidad (traspaso al reemplazo); vacío = titular actual.');
            $table->string('reason', 30)->comment('Origen: link (enlace inicial) o transfer (traspaso del correo institucional).');
            $table->auditColumns();
            $table->index(['user_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_user_assignments');
    }
};

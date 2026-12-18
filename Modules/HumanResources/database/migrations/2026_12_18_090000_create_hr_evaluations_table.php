<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluaciones de desempeño de los empleados (Talento Humano, fase 3). La interpretación sale del nivel de evaluación
 * activo que cubre el resultado (hr_evaluation_levels) y se copia aquí (nombre y color): cambiar los niveles no
 * altera las evaluaciones ya registradas (decisión del 2026-12-17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_evaluations', function (Blueprint $table): void {
            $table->comment('Evaluaciones de desempeño de los empleados (hoja de vida).');
            $table->id()->comment('Identificador de la evaluación.');
            $table->foreignId('employee_id')->comment('Empleado evaluado.')->constrained('hr_employees')->restrictOnDelete();
            $table->string('type', 20)->comment('Tipo de evaluación: annual, periodic o process.');
            $table->date('period_start')->comment('Inicio del período evaluado.');
            $table->date('period_end')->comment('Fin del período evaluado (igual o posterior al inicio).');
            $table->date('evaluated_on')->comment('Fecha en que se hizo la evaluación (no futura).');
            $table->decimal('result', 3, 2)->comment('Resultado de 1.00 a 5.00 con hasta dos decimales.');
            $table->string('interpretation', 100)->comment('Interpretación: nombre del nivel de evaluación que cubría el resultado al guardar.');
            $table->string('interpretation_color', 20)->comment('Color del nivel al guardar (danger, warning, success, info, primary o secondary).');
            $table->auditColumns();
            $table->index(['employee_id', 'evaluated_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_evaluations');
    }
};

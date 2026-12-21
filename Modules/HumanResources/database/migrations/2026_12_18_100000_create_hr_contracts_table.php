<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contratos de trabajo de los empleados (Talento Humano, fase 4). Un solo contrato activo por empleado: lo controla
 * ContractWorkflow con bloqueo del empleado (sin índice único condicional, SQLite y MySQL lo tratan distinto). Los
 * contratos no se eliminan: se terminan. Nombre e identificación se copian del empleado al crear: el contrato queda
 * como se firmó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_contracts', function (Blueprint $table): void {
            $table->comment('Contratos de trabajo de los empleados (Talento Humano).');
            $table->id()->comment('Identificador del contrato (nunca se expone: rutas y PDF usan el uuid).');
            $table->uuid('uuid')->unique()->comment('Identificador público del contrato en rutas y PDF.');
            $table->foreignId('employee_id')->comment('Empleado contratado.')->constrained('hr_employees')->restrictOnDelete();
            $table->string('identification', 20)->comment('Identificación del empleado al crear el contrato.');
            $table->string('full_name', 200)->comment('Nombres y apellidos del empleado al crear el contrato.');
            $table->string('contract_type', 30)->comment('Tipo de contrato y plantilla del PDF: fixed_term, indefinite, indefinite_trust o work_labor.');
            $table->date('hiring_date')->comment('Fecha de ingreso (inicio de labores).');
            $table->date('end_date')->nullable()->comment('Fecha de terminación pactada: obligatoria en término fijo (menos de un año).');
            $table->foreignId('position_id')->comment('Cargo contratado (opción de la característica Cargos).')
                ->constrained('hr_characteristic_options')->restrictOnDelete();
            $table->string('position_name', 150)->comment('Nombre del cargo al guardar el contrato (se imprime en el PDF).');
            $table->foreignId('service_point_id')->comment('Sede o centro de costo donde trabaja.')->constrained('service_points')->restrictOnDelete();
            $table->foreignId('work_municipality_id')->comment('Ciudad donde presta el servicio.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->unsignedSmallInteger('probation_days')->nullable()->comment('Período de prueba en días: obligatorio en término fijo.');
            $table->unsignedBigInteger('salary')->comment('Salario mensual en pesos enteros (dato sensible).');
            $table->string('work_schedule', 100)->nullable()->comment('Jornada: texto de la característica hr_work_schedule.');
            $table->string('job', 200)->nullable()->comment('Labor contratada con su verbo (ej. "duren las vacaciones del funcionario X"): obligatoria en obra o labor; el PDF imprime "durante el tiempo que {labor}".');
            $table->text('functions')->nullable()->comment('Labores para las cuales ha sido contratado (funciones del cargo, editables): solo en término fijo.');
            $table->string('observations', 500)->nullable()->comment('Observaciones del contrato.');
            $table->string('status', 20)->default('active')->index()->comment('Estado: active o terminated.');
            $table->date('retired_on')->nullable()->comment('Fecha de retiro (al terminar; igual o posterior al ingreso).');
            $table->string('retirement_reason', 300)->nullable()->comment('Motivo del retiro (al terminar).');
            $table->auditColumns();
            $table->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_contracts');
    }
};

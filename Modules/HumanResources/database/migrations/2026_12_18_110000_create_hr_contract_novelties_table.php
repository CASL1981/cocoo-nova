<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguridad social y novedades de un contrato (Talento Humano, fase 5). Cada novedad es una vigencia (inicio y fin
 * opcional) con las condiciones y las afiliaciones del empleado en ese tiempo. Las vigencias de un contrato no se
 * cruzan: una novedad nueva NO cierra la anterior, se pide corregirla (decisión del 2026-12-18). La primera alimenta
 * el PDF de la novedad de ingreso.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_contract_novelties', function (Blueprint $table): void {
            $table->comment('Seguridad social y novedades de los contratos de trabajo (Talento Humano).');
            $table->id()->comment('Identificador de la novedad.');
            $table->foreignId('contract_id')->comment('Contrato al que pertenece la novedad.')->constrained('hr_contracts')->restrictOnDelete();
            $table->date('starts_on')->comment('Inicio de la vigencia (no antes del ingreso del contrato).');
            $table->date('ends_on')->nullable()->comment('Fin de la vigencia; vacío = vigente. Las vigencias de un contrato no se cruzan.');
            $table->foreignId('position_id')->comment('Cargo en la vigencia (opción de la característica Cargos).')
                ->constrained('hr_characteristic_options')->restrictOnDelete();
            $table->string('position_name', 150)->comment('Nombre del cargo al guardar la novedad.');
            $table->foreignId('service_point_id')->comment('Sede o centro de operación en la vigencia.')->constrained('service_points')->restrictOnDelete();
            $table->string('contract_type', 30)->comment('Tipo de contrato en la vigencia: fixed_term, indefinite, indefinite_trust o work_labor.');
            $table->unsignedBigInteger('salary')->comment('Salario mensual en pesos enteros en la vigencia (dato sensible).');
            $table->string('work_schedule', 100)->nullable()->comment('Jornada: texto de la característica hr_work_schedule.');
            $table->string('eps', 100)->comment('EPS: texto de la característica hr_eps.');
            $table->string('pension_fund', 100)->comment('Fondo de pensiones: texto de la característica hr_pension_fund.');
            $table->string('severance_fund', 100)->nullable()->comment('Fondo de cesantías: texto de la característica hr_severance_fund; vacío = sin fondo.');
            $table->string('arl', 100)->comment('ARL: texto de la característica hr_arl.');
            $table->string('arl_risk_level', 3)->comment('Clase de riesgo de la ARL: I a V (Decreto 1772 de 1994).');
            $table->string('observations', 500)->nullable()->comment('Observaciones de la novedad.');
            $table->auditColumns();
            $table->index(['contract_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_contract_novelties');
    }
};

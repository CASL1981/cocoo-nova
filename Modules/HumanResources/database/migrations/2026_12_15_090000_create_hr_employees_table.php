<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empleados de Talento Humano (doc/especificacion-talento-humano.md, fase 1).
 *
 * - El empleado es independiente del usuario: user_id es opcional y único (un usuario tiene como máximo un empleado).
 *   El cargo de un usuario se lee de su empleado (decisión del 2026-12-15); proceso y sede del usuario no cambian.
 * - El área del empleado es el proceso de su cargo (hr_characteristic_options.process_id): no se guarda aparte.
 * - Los datos personales son opcionales en la base para poder cargar el histórico incompleto del sistema anterior;
 *   la pantalla los exige al guardar (EmployeeForm). La identificación es única incluidos los eliminados.
 * - Vivienda y estado civil guardan el texto de la opción de la característica de Talento Humano, como en proveedores.
 * - is_pep, manages_public_resources y population_groups son datos sensibles (permiso employees-process).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_employees', function (Blueprint $table): void {
            $table->comment('Empleados de la empresa (Talento Humano): datos personales, de contacto y laborales.');
            $table->id()->comment('Identificador del empleado.');
            $table->foreignId('user_id')->nullable()->unique()->comment('Usuario del sistema del empleado; el empleado manda en sus datos. Pasa al reemplazo al traspasar el correo institucional.')
                ->constrained('users')->nullOnDelete();
            $table->string('document_type', 10)->comment('Tipo de documento de identidad (RC, CC, TI, CE, PAS).');
            $table->string('identification', 15)->unique()->comment('Número de identificación, sin puntos; único incluidos los eliminados.');
            $table->foreignId('expedition_municipality_id')->nullable()->comment('Ciudad de expedición del documento.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('first_name', 100)->comment('Nombres del empleado.');
            $table->string('last_name', 100)->comment('Apellidos del empleado.');
            $table->string('email', 150)->unique()->comment('Correo electrónico personal; único.');
            $table->string('institutional_email', 150)->nullable()->index()->comment('Correo institucional asignado al empleado (opcional). Si existe es su correo de ingreso; único entre los empleados activos; el retirado lo conserva como historial.');
            $table->string('housing_type', 50)->nullable()->comment('Tipo de vivienda: texto de la opción de la característica hr_housing_type.');
            $table->string('address', 250)->nullable()->comment('Dirección de residencia.');
            $table->string('neighborhood', 100)->nullable()->comment('Barrio de residencia (lo pide la novedad de ingreso).');
            $table->string('photo_path')->nullable()->comment('Ruta de la foto del empleado en el disco privado (local); sale en la novedad de ingreso.');
            $table->unsignedTinyInteger('stratum')->nullable()->comment('Estrato socioeconómico de la vivienda (1 a 6).');
            $table->string('mobile_phone', 20)->nullable()->comment('Teléfono celular del empleado.');
            $table->string('emergency_phone', 20)->nullable()->comment('Teléfono del contacto de emergencia.');
            $table->foreignId('residence_municipality_id')->nullable()->comment('Ciudad de residencia.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('gender', 1)->nullable()->comment('Sexo: F, M u O.');
            $table->date('birth_date')->nullable()->comment('Fecha de nacimiento.');
            $table->foreignId('birth_municipality_id')->nullable()->comment('Ciudad de nacimiento.')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('blood_type', 3)->nullable()->comment('Grupo sanguíneo y RH (A+, O-...).');
            $table->string('marital_status', 30)->nullable()->comment('Estado civil: texto de la opción de la característica hr_marital_status.');
            $table->unsignedTinyInteger('children_count')->default(0)->comment('Número de hijos.');
            $table->string('military_card_number', 30)->nullable()->comment('Número de la libreta militar.');
            $table->string('military_card_class', 10)->nullable()->comment('Clase de la libreta militar: first o second.');
            $table->string('military_district', 50)->nullable()->comment('Distrito militar que expidió la libreta.');
            $table->foreignId('position_id')->comment('Cargo: opción de la característica Cargos; su proceso es el área del empleado.')
                ->constrained('hr_characteristic_options')->restrictOnDelete();
            $table->foreignId('service_point_id')->comment('Sede (centro de operación) donde trabaja el empleado.')
                ->constrained('service_points')->restrictOnDelete();
            $table->boolean('is_pep')->default(false)->comment('Persona expuesta políticamente (dato sensible).');
            $table->boolean('manages_public_resources')->default(false)->comment('Administra recursos públicos (dato sensible).');
            $table->json('population_groups')->nullable()->comment('Grupos de población especial: opciones de hr_population_group (dato sensible).');
            $table->string('status', 20)->default('active')->comment('Estado: active o inactive.');
            $table->auditColumns();

            $table->index(['status', 'last_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_employees');
    }
};

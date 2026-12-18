<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hoja de vida del empleado (doc/especificacion-talento-humano.md, fase 2): grupo familiar, experiencia laboral e
 * información académica. Cada línea pertenece a un empleado y se elimina lógicamente (con auditoría).
 *
 * - Parentesco, nivel educativo y modalidad guardan el texto de la opción de la característica de Talento Humano.
 * - Familiares únicos por empleado (identificación y nombre) sin contar los eliminados: lo valida SaveFamilyMember,
 *   porque un índice único con deleted_at no sirve en MySQL (los NULL no se comparan como iguales).
 * - illness (familiar) y salary (experiencia) son datos sensibles (permiso employees-process).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_family_members', function (Blueprint $table): void {
            $table->comment('Grupo familiar del empleado (hoja de vida).');
            $table->id()->comment('Identificador del familiar.');
            $table->foreignId('employee_id')->comment('Empleado al que pertenece el familiar.')->constrained('hr_employees')->restrictOnDelete();
            $table->string('document_type', 10)->nullable()->comment('Tipo de documento del familiar (opcional).');
            $table->string('identification', 15)->nullable()->comment('Identificación del familiar (opcional); única por empleado entre los no eliminados.');
            $table->string('name', 150)->comment('Nombres y apellidos del familiar; únicos por empleado entre los no eliminados.');
            $table->string('kinship', 100)->comment('Parentesco: opción de la característica hr_kinship.');
            $table->date('birth_date')->comment('Fecha de nacimiento del familiar.');
            $table->string('education_level', 100)->nullable()->comment('Nivel educativo: opción de la característica hr_education_level.');
            $table->string('profession', 150)->nullable()->comment('Profesión.');
            $table->string('occupation', 150)->nullable()->comment('Ocupación actual.');
            $table->string('company', 150)->nullable()->comment('Empresa donde trabaja.');
            $table->string('phone', 20)->nullable()->comment('Teléfono de contacto.');
            $table->string('illness', 255)->nullable()->comment('Enfermedad o condición de salud (dato sensible).');
            $table->auditColumns();
            $table->index(['employee_id', 'identification']);
        });

        Schema::create('hr_work_experiences', function (Blueprint $table): void {
            $table->comment('Experiencia laboral del empleado (hoja de vida).');
            $table->id()->comment('Identificador de la experiencia.');
            $table->foreignId('employee_id')->comment('Empleado al que pertenece la experiencia.')->constrained('hr_employees')->restrictOnDelete();
            $table->string('company', 200)->comment('Empresa.');
            $table->string('nature', 20)->comment('Naturaleza de la empresa: private, public o mixed.');
            $table->string('position', 150)->comment('Cargo desempeñado.');
            $table->string('immediate_supervisor', 150)->nullable()->comment('Jefe inmediato.');
            $table->date('start_date')->comment('Fecha de inicio.');
            $table->date('end_date')->nullable()->comment('Fecha de retiro; vacío = trabajo actual.');
            $table->foreignId('municipality_id')->nullable()->comment('Ciudad de la empresa (ubicación geográfica de nivel ciudad).')
                ->constrained('geographic_locations')->restrictOnDelete();
            $table->string('phone', 20)->nullable()->comment('Teléfono de la empresa.');
            $table->string('contract_type', 100)->nullable()->comment('Tipo de contrato: opción de la característica hr_contract_type.');
            $table->unsignedBigInteger('salary')->nullable()->comment('Último salario en pesos enteros (dato sensible).');
            $table->text('main_duties')->nullable()->comment('Funciones principales.');
            $table->text('reason_for_leaving')->nullable()->comment('Motivo de retiro.');
            $table->auditColumns();
        });

        Schema::create('hr_academic_records', function (Blueprint $table): void {
            $table->comment('Información académica del empleado (hoja de vida).');
            $table->id()->comment('Identificador del registro académico.');
            $table->foreignId('employee_id')->comment('Empleado al que pertenece el registro.')->constrained('hr_employees')->restrictOnDelete();
            $table->string('education_level', 100)->comment('Nivel educativo: opción de la característica hr_education_level.');
            $table->string('academic_modality', 100)->nullable()->comment('Modalidad: opción de la característica hr_academic_modality.');
            $table->boolean('graduated')->default(false)->comment('Se graduó.');
            $table->string('degree', 200)->nullable()->comment('Título obtenido o programa cursado.');
            $table->string('institution', 200)->comment('Institución educativa.');
            $table->string('duration', 50)->nullable()->comment('Duración (texto libre, ej. 5 años, 120 horas).');
            $table->date('completion_date')->nullable()->comment('Fecha de terminación o de grado; no futura si se graduó.');
            $table->string('professional_card', 50)->nullable()->comment('Número de tarjeta profesional.');
            $table->auditColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_academic_records');
        Schema::dropIfExists('hr_work_experiences');
        Schema::dropIfExists('hr_family_members');
    }
};

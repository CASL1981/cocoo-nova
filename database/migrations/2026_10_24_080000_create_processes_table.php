<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Procesos (áreas) de la organización y reemplazos de sus directores.
 *
 * El proceso define quién aprueba las requisiciones del módulo Administrativo y la vinculación
 * de proveedores (su director o un reemplazo). users.process_id se crea con la tabla users y su
 * llave foránea en add_foreign_keys_to_users_table.
 */
return new class extends Migration
{
    /**
     * Crea processes y process_substitutions.
     *
     * - processes.director_id con nullOnDelete: si el usuario director se borra físicamente, el proceso
     *   queda sin director (no se pierde el proceso). Los directores se cargan de la hoja processes de
     *   DB.xlsx (ProcessDirectorSeeder).
     * - process_substitutions con cascadeOnDelete en proceso y suplente: un reemplazo no tiene sentido sin
     *   cualquiera de los dos.
     * - scope por defecto 'all' (SubstitutionScope::All): el reemplazo hace todo lo del director; con
     *   'requisitions' solo revisa requisiciones (ProcessSubstitution::covering()).
     * - ends_on null = reemplazo permanente. Ej.: starts_on 2026-12-01 y ends_on 2026-12-15 cubre del 1 al
     *   15 de diciembre inclusive.
     * - Índice (process_id, starts_on, ends_on): la consulta frecuente es "reemplazos vigentes del proceso X
     *   en la fecha D" (starts_on ≤ D y ends_on nulo o ≥ D).
     */
    public function up(): void
    {
        Schema::create('processes', function (Blueprint $table): void {
            $table->comment('Procesos (áreas) de la organización; cada uno con un director que aprueba sus requisiciones.');
            $table->id()->comment('Identificador del proceso.');
            $table->string('name', 100)->unique()->comment('Nombre del proceso (ej. Gerencia, Administrativo).');
            $table->foreignId('director_id')->nullable()->comment('Usuario director del proceso; aprueba las requisiciones de sus integrantes.')
                ->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active')->comment('Estado del proceso: active o inactive.');
            $table->auditColumns();
        });

        Schema::create('process_substitutions', function (Blueprint $table): void {
            $table->comment('Reemplazos de directores de proceso: el reemplazo aprueba junto con el titular durante la vigencia.');
            $table->id()->comment('Identificador del reemplazo.');
            $table->foreignId('process_id')->comment('Proceso cuyo director es reemplazado.')
                ->constrained('processes')->cascadeOnDelete();
            $table->foreignId('substitute_id')->comment('Usuario que aprueba en reemplazo del director.')
                ->constrained('users')->cascadeOnDelete();
            $table->date('starts_on')->comment('Fecha de inicio del reemplazo.');
            $table->date('ends_on')->nullable()->comment('Fecha de fin del reemplazo; vacía indica una asignación permanente.');
            $table->string('scope', 20)->default('all')
                ->comment('Alcance: all (todas las funciones del proceso) o requisitions (solo revisa requisiciones).');
            $table->text('observations')->nullable()->comment('Motivo u observaciones del reemplazo (ej. vacaciones).');
            $table->auditColumns();
            $table->index(['process_id', 'starts_on', 'ends_on']);
        });
    }

    /**
     * Elimina primero los reemplazos (dependen de processes) y luego los procesos.
     */
    public function down(): void
    {
        Schema::dropIfExists('process_substitutions');

        Schema::dropIfExists('processes');
    }
};

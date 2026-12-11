<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reevaluación de proveedores (formato FO-400-38 v4, decisiones del 2026-12-04): criterios de desempeño editables
 * con su peso y tres parámetros, y una reevaluación por proveedor administrativo de impacto alto y año, con copia de
 * los criterios vigentes al crearla, sus soportes y el resultado (Aprobado, Condicional, Suspendido; solo informa).
 */
return new class extends Migration
{
    /**
     * Crea cuatro tablas: criterios de reevaluación, reevaluaciones, sus ítems (copia de los criterios) y soportes.
     *
     * Escala por defecto de cada criterio: baja 1, media 4, alta 5 (las del formato FO-400-38).
     * Calificación (Reevaluation::grade()) = Σ(escala × peso) / Σ(peso × escala alta) × 100, con 2 decimales.
     * Ej.: pesos 40/30/30, escalas obtenidas 5/4/3 y máxima 5 → (200 + 120 + 90) / 500 × 100 = 82 → Aprobado.
     *
     * - administrative_reevaluations: (provider_linkage_id, year) no es único; la regla "una por proveedor y
     *   año" la valida ReevaluationWorkflow (un borrador eliminado lógicamente no debe impedir crear otra).
     *   restrictOnDelete hacia la vinculación conserva el historial; finalized_by con nullOnDelete.
     * - Ítems y soportes con cascadeOnDelete: no existen sin su reevaluación. El ítem apunta al criterio con
     *   nullOnDelete porque guarda copia de los textos, pesos y escalas (excepción a la regla 5): editar o borrar
     *   el criterio no cambia reevaluaciones ya hechas.
     */
    public function up(): void
    {
        Schema::create('administrative_reevaluation_criteria', function (Blueprint $table): void {
            $table->comment('Criterios de desempeño del FO-400-38 (reevaluación de proveedores): peso y tres parámetros con su escala.');
            $table->id()->comment('Identificador del criterio.');
            $table->unsignedSmallInteger('sort_order')->default(0)->comment('Orden en el formato (1, 2, 3…).');
            $table->string('name', 150)->unique()->comment('Nombre del criterio (ej. Tiempo de entrega del producto); único incluidos eliminados.');
            $table->string('description', 255)->nullable()->comment('Qué se evalúa (ej. Entrega en el tiempo pactado).');
            $table->unsignedTinyInteger('weight')->comment('Peso sobre 100 (puntaje sobre 100); los criterios activos suman 100.');
            $table->string('low_label', 150)->comment('Parámetro de la escala baja (ej. > tiempo pactado).');
            $table->unsignedTinyInteger('low_value')->default(1)->comment('Escala del parámetro bajo.');
            $table->string('mid_label', 150)->comment('Parámetro de la escala media (ej. = tiempo pactado).');
            $table->unsignedTinyInteger('mid_value')->default(4)->comment('Escala del parámetro medio.');
            $table->string('high_label', 150)->comment('Parámetro de la escala alta (ej. < tiempo pactado).');
            $table->unsignedTinyInteger('high_value')->default(5)->comment('Escala del parámetro alto (escala máxima del criterio).');
            $table->json('intermediate_labels')->nullable()->comment('Descripciones opcionales de las escalas intermedias (ej. 2 y 3): {"escala": "texto"}.');
            $table->string('status', 20)->default('active')->index()->comment('Estado: active o inactive (solo los activos entran a las reevaluaciones nuevas).');
            $table->auditColumns();
        });

        Schema::create('administrative_reevaluations', function (Blueprint $table): void {
            $table->comment('Reevaluaciones de proveedores (FO-400-38): una por vinculación administrativa de impacto alto y año.');
            $table->id()->comment('Identificador de la reevaluación.');
            $table->foreignId('provider_linkage_id')->comment('Vinculación administrativa del proveedor reevaluado.')
                ->constrained('provider_linkages')->restrictOnDelete();
            $table->unsignedSmallInteger('year')->comment('Año evaluado (el de la fecha de evaluación); una reevaluación por proveedor y año.');
            $table->date('evaluated_on')->comment('Fecha de la reevaluación.');
            $table->string('supply_type', 20)->comment('Bien o servicio (copiado del criterio de evaluación FO-400-37): good o service.');
            $table->string('supply_description', 255)->comment('Bien o servicio que provee (B/S que provee).');
            $table->decimal('score', 5, 2)->nullable()->comment('Calificación sobre 100: Σ(escala × peso) / Σ(peso × escala máxima) × 100; vacía mientras falten criterios.');
            $table->string('result', 20)->nullable()->comment('Resultado: approved (> 70), conditional (> 60) o suspended (≤ 60); solo informa.');
            $table->text('conditions')->nullable()->comment('Criterios condicionados.');
            $table->text('observations')->nullable()->comment('Observaciones de la reevaluación.');
            $table->string('status', 20)->default('draft')->index()->comment('Estado: draft (en edición) o finalized (no se modifica).');
            $table->timestamp('finalized_at')->nullable()->comment('Fecha en que se finalizó.');
            $table->foreignId('finalized_by')->nullable()->comment('Usuario que la finalizó.')->constrained('users')->nullOnDelete();
            $table->auditColumns();

            $table->index(['provider_linkage_id', 'year'], 'admin_reevaluations_linkage_year_index');
        });

        Schema::create('administrative_reevaluation_items', function (Blueprint $table): void {
            $table->comment('Criterios de una reevaluación: copia del criterio al crearla y escala obtenida (sin auditoría propia).');
            $table->id()->comment('Identificador de la línea.');
            $table->foreignId('reevaluation_id')->comment('Reevaluación.')->constrained('administrative_reevaluations')->cascadeOnDelete();
            // Nombre explícito: MySQL limita los nombres de llaves a 64 caracteres (lección 19).
            $table->foreignId('reevaluation_criterion_id')->nullable()->comment('Criterio de origen (referencia; los textos se copian).')
                ->constrained('administrative_reevaluation_criteria', indexName: 'admin_reevaluation_items_criterion_fk')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->comment('Orden en el formato.');
            $table->string('name', 150)->comment('Nombre del criterio al crear la reevaluación.');
            $table->string('description', 255)->nullable()->comment('Qué se evalúa.');
            $table->unsignedTinyInteger('weight')->comment('Peso sobre 100.');
            $table->string('low_label', 150)->comment('Parámetro bajo.');
            $table->unsignedTinyInteger('low_value')->comment('Escala del parámetro bajo.');
            $table->string('mid_label', 150)->comment('Parámetro medio.');
            $table->unsignedTinyInteger('mid_value')->comment('Escala del parámetro medio.');
            $table->string('high_label', 150)->comment('Parámetro alto.');
            $table->unsignedTinyInteger('high_value')->comment('Escala del parámetro alto (máxima).');
            $table->json('intermediate_labels')->nullable()->comment('Descripciones de las escalas intermedias copiadas del criterio: {"escala": "texto"}.');
            $table->unsignedTinyInteger('scale')->nullable()->comment('Escala obtenida (cualquier entero de la baja a la alta); vacía = sin calificar.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        Schema::create('administrative_reevaluation_documents', function (Blueprint $table): void {
            $table->comment('Soportes de una reevaluación (ej. certificado de la ARL), en el disco privado.');
            $table->id()->comment('Identificador del soporte.');
            $table->foreignId('reevaluation_id')->comment('Reevaluación.')->constrained('administrative_reevaluations')->cascadeOnDelete();
            $table->string('description', 150)->comment('Qué es el soporte.');
            $table->string('path', 255)->comment('Ruta del archivo en el disco local.');
            $table->string('original_name', 255)->comment('Nombre original del archivo.');
            $table->foreignId('uploaded_by')->nullable()->comment('Usuario que lo cargó.')->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->comment('Fecha de carga.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });
    }

    /** Elimina las tablas en orden inverso de dependencia (primero las hijas). */
    public function down(): void
    {
        Schema::dropIfExists('administrative_reevaluation_documents');
        Schema::dropIfExists('administrative_reevaluation_items');
        Schema::dropIfExists('administrative_reevaluations');
        Schema::dropIfExists('administrative_reevaluation_criteria');
    }
};

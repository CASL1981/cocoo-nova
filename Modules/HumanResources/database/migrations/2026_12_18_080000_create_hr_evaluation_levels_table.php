<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Niveles de interpretación de las evaluaciones de desempeño, configurables por los usuarios (decisión del
 * 2026-12-17). Cada nivel cubre un rango de resultados [min_result, max_result] con dos decimales; los activos no
 * se cruzan. La evaluación copia el nombre y el color del nivel al guardarse, así los cambios no la alteran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_evaluation_levels', function (Blueprint $table): void {
            $table->comment('Niveles de interpretación de las evaluaciones de desempeño (configurables).');
            $table->id()->comment('Identificador del nivel.');
            $table->string('name', 100)->comment('Nombre del nivel (ej. Crítica, Aceptable, Satisfactorio).');
            $table->decimal('min_result', 3, 2)->comment('Resultado mínimo del rango, incluido (1.00 a 5.00).');
            $table->decimal('max_result', 3, 2)->comment('Resultado máximo del rango, incluido (1.00 a 5.00).');
            $table->string('color', 20)->comment('Color de la insignia: danger, warning, success, info, primary o secondary.');
            $table->string('status', 20)->default('active')->comment('Estado: active o inactive; solo los activos interpretan.');
            $table->auditColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_evaluation_levels');
    }
};

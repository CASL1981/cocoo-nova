<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Festivos de Colombia (Configuración → Festivos). Base del servicio BusinessDays para todo cálculo de
 * días hábiles: corte de requisiciones, plazo de revisión, recibido automático e indicadores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table): void {
            $table->comment('Días festivos: no son hábiles para los plazos y fechas de corte de la aplicación.');
            $table->id()->comment('Identificador del festivo.');
            $table->date('date')->unique()->comment('Fecha del festivo (única, incluidos los eliminados).');
            $table->string('name', 150)->comment('Nombre de la celebración (ej. Día de la Independencia).');
            $table->auditColumns();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
    }
};

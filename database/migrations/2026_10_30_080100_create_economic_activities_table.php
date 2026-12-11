<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo CIIU Rev. 4 A.C. (DIAN). Se carga con ReferenceCatalogSeeder desde database/data/ciiu.csv
 * y se mantiene en Configuración → Actividades económicas (CIIU).
 */
return new class extends Migration
{
    /**
     * Crea economic_activities. code es char(4) único porque los códigos CIIU son siempre de cuatro dígitos
     * con ceros a la izquierda (ej. 0010, 4645); por eso EconomicActivityImporter completa los ceros que
     * Excel quita. status por defecto 'active'.
     */
    public function up(): void
    {
        Schema::create('economic_activities', function (Blueprint $table): void {
            $table->comment('Actividades económicas CIIU Rev. 4 adaptada para Colombia (DIAN), incluidos los códigos especiales 0010, 0081, 0082 y 0090.');
            $table->id()->comment('Identificador de la actividad.');
            $table->char('code', 4)->unique()->comment('Código CIIU de cuatro dígitos.');
            $table->string('description', 255)->comment('Descripción oficial de la actividad.');
            $table->string('status', 20)->default('active')->comment('Estado: active o inactive (inactiva no se ofrece en el buscador del FO-300-01).');
            $table->auditColumns();
        });
    }

    /**
     * Elimina el catálogo CIIU.
     */
    public function down(): void
    {
        Schema::dropIfExists('economic_activities');
    }
};

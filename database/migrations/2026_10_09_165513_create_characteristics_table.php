<?php

use App\Enums\Status;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Características generales: listas configurables por el usuario (ej. pending_category, vat_rates,
 * provider_company_type) cuyos valores son las filas de characteristic_options. El código las ubica por
 * code, así que las listas crecen sin tocar código.
 */
return new class extends Migration
{
    /**
     * Crea characteristics. code es único (incluidos los eliminados, porque el índice no filtra deleted_at)
     * y status nace Active. softDeletes + userstamps + userstampSoftDeletes = auditoría completa (anterior
     * al macro auditColumns()).
     */
    public function up(): void
    {
        Schema::create('characteristics', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->comment('Nombre visible de la característica');
            $table->string('code', 100)->unique()->comment('Identificador interno en snake_case usado por el código para ubicar esta característica');
            $table->enum('status', Status::cases())->default(Status::Active)->comment('Estado de la característica: active o inactive');
            $table->softDeletes();
            $table->userstamps();
            $table->userstampSoftDeletes();
            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla de características (characteristic_options debe revertirse antes).
     */
    public function down(): void
    {
        Schema::dropIfExists('characteristics');
    }
};

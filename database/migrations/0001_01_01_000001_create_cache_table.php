<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas estándar de Laravel para el almacén de caché 'database' (cache) y sus bloqueos atómicos
 * (cache_locks, usados por Cache::lock()). Se dejan como las genera el framework, sin comentarios de
 * columna: no son tablas de negocio.
 */
return new class extends Migration
{
    /**
     * Crea cache (clave → valor serializado con su vencimiento en marca de tiempo Unix) y cache_locks
     * (clave del bloqueo, dueño y vencimiento). El índice de expiration permite purgar lo vencido.
     */
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->bigInteger('expiration')->index();
        });
    }

    /**
     * Elimina las dos tablas de caché.
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};

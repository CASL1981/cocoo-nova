<?php

use App\Enums\Status;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opciones (valores) de cada característica general. Los módulos suelen guardar el texto de la opción
 * (name), no su id, para que el dato histórico no cambie si la opción se edita.
 */
return new class extends Migration
{
    /**
     * Crea characteristic_options. constrained() sin acción ON DELETE = restrict: no se puede borrar
     * físicamente una característica con opciones (el borrado normal es lógico). status nace Active.
     */
    public function up(): void
    {
        Schema::create('characteristic_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('characteristic_id')->comment('Característica a la que pertenece esta opción')->constrained();
            $table->string('name', 150)->comment('Valor de la opción, visible al usuario');
            $table->enum('status', Status::cases())->default(Status::Active)->comment('Estado de la opción: active o inactive');
            $table->softDeletes();
            $table->userstamps();
            $table->userstampSoftDeletes();
            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla de opciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('characteristic_options');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Llaves de acceso (passkeys / WebAuthn) de Fortify: cada fila es una credencial registrada por un
 * usuario (User implementa PasskeyUser). Migración publicada por el paquete, sin comentarios de columna.
 */
return new class extends Migration
{
    /**
     * Crea passkeys. cascadeOnDelete: si el usuario se borra físicamente, sus credenciales no tienen
     * sentido y se eliminan con él (el borrado lógico de User no las toca). credential_id es único
     * porque el navegador identifica la credencial por ese valor; credential guarda la llave pública en JSON.
     * El índice de user_id agiliza listar las llaves de un usuario al iniciar sesión.
     */
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('credential_id')->unique();
            $table->json('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    /**
     * Elimina la tabla de llaves de acceso.
     */
    public function down(): void
    {
        Schema::dropIfExists('passkeys');
    }
};

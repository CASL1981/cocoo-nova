<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notificaciones en base de datos de Laravel (canal "database"): alimentan la campana del menú superior.
 * Estructura estándar del framework; solo se agregan los comentarios del proyecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->comment('Notificaciones de la campana del menú superior (canal database de Laravel).');
            $table->uuid('id')->primary()->comment('Identificador de la notificación.');
            $table->string('type')->comment('Clase de la notificación.');
            $table->morphs('notifiable');
            $table->text('data')->comment('Contenido en JSON: título, mensaje, enlace e ícono.');
            $table->timestamp('read_at')->nullable()->comment('Fecha en que el usuario la leyó; vacía = no leída.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};

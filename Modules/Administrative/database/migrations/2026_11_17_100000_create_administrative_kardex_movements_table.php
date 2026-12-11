<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kardex de los artículos de inventario propio (Administrativo → Kardex). Reemplaza la hoja física
 * (Fecha, Entradas, Salidas, Saldo, Observación, Recibe). Los movimientos no se editan ni se eliminan:
 * un error se corrige con una anulación (movimiento contrario).
 */
return new class extends Migration
{
    /**
     * Crea administrative_kardex_movements. Solo escribe aquí RegisterKardexMovement.
     *
     * Saldo: balance = balance del movimiento anterior + quantity. Ej.: saldo 10, salida −3 → balance 7.
     * Una anulación (void) registra la cantidad contraria: anular esa salida = +3 → balance 10.
     *
     * - article_id con restrictOnDelete: el historial del kardex nunca se pierde por borrar un artículo.
     * - received_by con nullOnDelete: si un usuario se borrara físicamente, el movimiento se conserva sin él.
     * - source_type/source_id: referencia polimórfica sin llave foránea (puede apuntar a distintas tablas).
     * - voided_movement_id unique: un movimiento se anula una sola vez; restrictOnDelete protege la pareja.
     * - Índice (article_id, moved_on, id): recorre el kardex de un artículo en orden cronológico y obtiene el
     *   último movimiento (saldo y fecha mínima del siguiente). Índice (source_type, source_id): busca los
     *   movimientos generados por una entrega o recepción.
     */
    public function up(): void
    {
        Schema::create('administrative_kardex_movements', function (Blueprint $table): void {
            $table->comment('Movimientos del kardex de inventario propio, en orden cronológico por artículo.');
            $table->id()->comment('Identificador del movimiento.');
            $table->foreignId('article_id')->comment('Artículo de inventario propio.')
                ->constrained('administrative_articles')->restrictOnDelete();
            $table->date('moved_on')->comment('Fecha del movimiento (no anterior al último del artículo ni futura).');
            $table->string('type', 20)->comment('Tipo: opening (saldo inicial), entry, exit, adjustment o void (anulación).');
            $table->integer('quantity')->comment('Cantidad con signo: positiva suma al saldo, negativa lo resta.');
            $table->unsignedInteger('balance')->comment('Saldo del artículo después del movimiento.');
            $table->string('observations', 255)->nullable()->comment('Observación (ej. pedido de papelería de septiembre).');
            $table->foreignId('received_by')->nullable()->comment('Usuario que recibe (obligatorio en las salidas).')
                ->constrained('users')->nullOnDelete();
            $table->string('source_type')->nullable()->comment('Origen automático (entrega de requisición o recepción de OC); null = manual.');
            $table->unsignedBigInteger('source_id')->nullable()->comment('Id del registro de origen.');
            $table->foreignId('voided_movement_id')->nullable()->unique()->comment('Movimiento que esta anulación corrige.')
                ->constrained('administrative_kardex_movements')->restrictOnDelete();
            $table->auditColumns();

            $table->index(['article_id', 'moved_on', 'id']);
            $table->index(['source_type', 'source_id']);
        });
    }

    /** Elimina la tabla del kardex. */
    public function down(): void
    {
        Schema::dropIfExists('administrative_kardex_movements');
    }
};

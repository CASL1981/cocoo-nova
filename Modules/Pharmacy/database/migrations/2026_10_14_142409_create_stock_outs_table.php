<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agotados de medicamentos reportados por circulares (Farmacia → Agotados, slug stock-outs, modelo StockOut).
 * Al guardar un ítem de pendiente, SavePendingItem busca un agotado activo con el mismo generic_code y, si existe,
 * marca el ítem Agotado y copia circular_number.
 */
return new class extends Migration
{
    /**
     * Crea pharmacy_stock_outs.
     *
     * Auditoría con el macro auditColumns() (2026-12-10: antes las columnas estaban escritas a mano; mismo resultado).
     * Regla "como máximo un agotado activo por código genérico": no la impone la base (el índice no es único,
     * porque los inactivos y eliminados repiten código); la validan SaveStockOut y StockOutPolicy::toggle/restore.
     */
    public function up(): void
    {
        Schema::create('pharmacy_stock_outs', function (Blueprint $table): void {
            $table->id()->comment('Identificador del registro de agotado.');
            $table->string('generic_name')->comment('Nombre genérico del medicamento reportado como agotado.');
            $table->string('product_name')->comment('Nombre comercial del producto agotado.');
            $table->string('brand', 150)->nullable()->comment('Laboratorio o marca del producto.');
            $table->string('classification', 150)->nullable()->comment('Clasificación del agotado según la circular.');
            $table->string('circular_number', 50)->comment('Número de la circular que reporta el agotado.');
            $table->date('circular_date')->comment('Fecha de emisión de la circular.');
            $table->string('generic_code', 50)->comment('Código genérico para homologar con el ERP y detectar agotados automáticamente.');
            $table->string('status', 20)->default('active')->comment('Activo mientras persiste el desabastecimiento; Compras lo inactiva manualmente.');

            $table->auditColumns();

            // Búsqueda frecuente: detección de agotados activos al registrar solicitudes.
            $table->index(['generic_code', 'status']);
            $table->index('circular_number');

            $table->comment('Productos agotados reportados por circulares, mantenidos por Compras.');
        });
    }

    /**
     * Elimina la tabla de agotados.
     */
    public function down(): void
    {
        Schema::dropIfExists('pharmacy_stock_outs');
    }
};

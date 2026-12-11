<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saldos de inventario de Oficina Principal cargados desde el ERP (modelo InventoryBalance, línea de permisos
 * inventory-balances). Los llena ImportInventoryBalances y los descuenta AssignSentQuantity.
 */
return new class extends Migration
{
    /**
     * Crea pharmacy_inventory_balances.
     *
     * - item único: una fila por ítem del ERP; la carga suma la columna Disponible de las filas repetidas del
     *   mismo ProductId. Ej.: dos filas del ítem 123 con 5 y 7 disponibles → available_quantity 12.
     * - available_quantity es unsigned: un Disponible negativo rechaza la carga completa (lo valida la importación).
     * - Saldo de un código genérico = Σ(available_quantity − assigned_quantity) de sus filas.
     *   Ej.: filas 12 − 4 y 3 − 0 → saldo 11.
     * - product_id con nullOnDelete: los ítems no homologados se guardan sin producto (no suman a ningún genérico).
     * - Sin SoftDeletes ni Userstamps completos (solo created_by, sin FK): cada carga reemplaza la anterior.
     */
    public function up(): void
    {
        Schema::create('pharmacy_inventory_balances', function (Blueprint $table): void {
            $table->id()->comment('Identificador del saldo.');
            $table->string('item', 50)->unique()->comment('Ítem del ERP (columna ProductId del archivo); coincide con shopping_products.item.');
            $table->string('product_name')->nullable()->comment('Nombre del producto según el ERP (columna ProductName).');
            $table->foreignId('product_id')->nullable()->comment('Producto homologado del catálogo; null si el ítem no existe en el catálogo.')
                ->constrained('shopping_products')->nullOnDelete();
            $table->string('generic_code', 50)->nullable()->index()->comment('Código genérico del producto homologado (snapshot); clave del cruce con los ítems de pendientes.');
            $table->unsignedInteger('available_quantity')->comment('Cantidad disponible cargada (suma de la columna Disponible del ERP por ítem).');
            $table->unsignedInteger('assigned_quantity')->default(0)->comment('Cantidad asignada a ítems de pendientes desde esta carga; saldo = disponible − asignado.');
            $table->date('cut_off_date')->comment('Fecha de corte de la información cargada (la digita el usuario).');

            // Sin eliminación lógica (decisión de negocio): cada carga reemplaza por completo la anterior.
            $table->timestamp('created_at')->nullable()->comment('Fecha y hora de la carga; las asignaciones posteriores descuentan del saldo.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación (asignaciones).');
            $table->unsignedBigInteger('created_by')->nullable()->index()->comment('Usuario que realizó la carga.');

            $table->comment('Inventario disponible de Oficina Principal cargado desde el ERP (última carga vigente).');
        });
    }

    /**
     * Elimina la tabla de saldos.
     */
    public function down(): void
    {
        Schema::dropIfExists('pharmacy_inventory_balances');
    }
};

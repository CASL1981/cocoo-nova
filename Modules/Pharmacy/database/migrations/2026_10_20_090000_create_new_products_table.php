<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes de productos nuevos (sin codificar) de las farmacias (Farmacia → Productos nuevos, slug new-products,
 * modelo NewProduct). Proceso independiente de los pendientes.
 */
return new class extends Migration
{
    /**
     * Crea pharmacy_new_products.
     *
     * - normalized_name: nombre en mayúsculas, sin tildes y con espacios simples. Ej.: "  Acetaminofén   500 mg"
     *   → "ACETAMINOFEN 500 MG". SaveNewProduct lo usa para bloquear duplicados (no es índice único porque la
     *   regla depende del estado y de si ya tiene ítem asociado).
     * - status por defecto 'unassigned' (Sin asignar). send_quantity no descuenta pharmacy_inventory_balances.
     * - user_id y product_id con restrictOnDelete: no se borran físicamente usuarios ni productos en uso.
     */
    public function up(): void
    {
        Schema::create('pharmacy_new_products', function (Blueprint $table): void {
            $table->id()->comment('Identificador de la solicitud de producto nuevo.');
            $table->string('product_name')->comment('Nombre del producto tal como lo escribe la farmacia (aún sin codificar).');
            $table->string('normalized_name')->comment('Nombre normalizado (mayúsculas, sin tildes ni espacios repetidos) para detectar duplicados.');
            $table->string('brand', 150)->nullable()->comment('Marca del producto, si la farmacia la conoce.');
            $table->unsignedInteger('quantity')->comment('Cantidad solicitada.');
            // Código de la sede (no FK), igual que en los ítems de pendientes.
            $table->string('destination_code', 20)->comment('Código de la farmacia solicitante (service_points.code).');
            $table->foreignId('user_id')->comment('Funcionario que registró la solicitud.')
                ->constrained('users')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->comment('Ítem del catálogo de Compras asociado al codificarse; obligatorio para asignar unidades.')
                ->constrained('shopping_products')->restrictOnDelete();
            $table->unsignedInteger('send_quantity')->nullable()->comment('Unidades enviadas; Oficina Principal las asigna manualmente (no descuenta el saldo del ERP).');
            $table->date('date_send')->nullable()->comment('Fecha de la última asignación de unidades.');
            $table->string('doc_number', 50)->nullable()->comment('Número TB del ERP; solo en solicitudes Cumplidas.');
            $table->text('observations')->nullable()->comment('Observaciones de la solicitud.');
            $table->string('status', 20)->default('unassigned')->comment('Sin asignar, Parcial, Cumplido o Rechazado.');

            $table->auditColumns();

            // Bloqueo de duplicados: nombre ya asociado o solicitud abierta en la misma farmacia.
            $table->index(['normalized_name', 'destination_code']);
            $table->index(['status', 'destination_code']);

            $table->comment('Solicitudes de productos nuevos (sin codificación en el inventario) de las farmacias.');
        });
    }

    /**
     * Elimina la tabla de productos nuevos.
     */
    public function down(): void
    {
        Schema::dropIfExists('pharmacy_new_products');
    }
};

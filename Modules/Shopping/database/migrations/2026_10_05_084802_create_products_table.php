<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de productos de Compras (medicamentos y dispositivos; modelo Product, slug products). Se carga desde la
 * hoja shopping_products de database/DB.xlsx (ProductSeeder + ProductImporter, clave item).
 */
return new class extends Migration
{
    /**
     * Crea shopping_products (antes products).
     *
     * - item único: código del ERP; los saldos del ERP (pharmacy_inventory_balances.item) se homologan por él.
     * - generic_name/generic_code: un mismo código genérico agrupa varias presentaciones; es la clave del cruce con
     *   agotados, pendientes y saldos.
     * - Cumple la regla 3 (2026-12-10): comentario de tabla y de cada columna, y auditoría con auditColumns().
     */
    public function up(): void
    {
        Schema::create('shopping_products', function (Blueprint $table) {
            $table->comment('Catálogo de productos de Compras (medicamentos y dispositivos médicos), homologado con el ERP por item.');
            $table->id()->comment('Identificador del producto.');
            $table->string('item', 50)->unique()->comment('Código del producto en el ERP (ítem); único.');
            $table->string('description', 255)->comment('Descripción comercial del producto.');
            $table->string('brand')->nullable()->comment('Marca o laboratorio del producto.');
            $table->string('atc', 20)->nullable()->comment('Clasificación ATC del medicamento.');
            $table->string('invima', 50)->nullable()->comment('Registro sanitario INVIMA.');
            $table->string('measure_unit', 50)->comment('Unidad de medida (caja, frasco, tableta…).');
            $table->string('presentation')->nullable()->comment('Presentación del producto (ej. "Caja x 100").');
            $table->string('concentration')->nullable()->comment('Concentración del producto (ej. "500 mg").');
            $table->string('pharmaceutical_form')->nullable()->comment('Forma farmacéutica.');
            $table->string('generic_name')->comment('Nombre genérico; agrupa las presentaciones de un mismo medicamento.');
            $table->string('generic_code', 50)->comment('Código genérico; clave del cruce con agotados, pendientes y saldos del ERP.');
            $table->decimal('tax_percentage', 5, 2)->nullable()->comment('Porcentaje de impuesto (IVA) del producto.');
            $table->unsignedBigInteger('supplier_nit')->nullable()->index()->comment('NIT del proveedor principal (primera opción de compra en el ERP), sin dígito de verificación.');
            $table->string('status', 20)->default('active')->comment('Estado del producto: active o inactive.');
            $table->auditColumns();
        });
    }

    /**
     * Elimina la tabla de productos.
     */
    public function down(): void
    {
        Schema::dropIfExists('shopping_products');
    }
};

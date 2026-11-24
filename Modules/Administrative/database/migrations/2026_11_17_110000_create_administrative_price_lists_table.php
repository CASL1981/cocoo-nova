<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Listas de precios por proveedor (Administrativo → Listas de precios). El precio vigente de un
 * artículo es el de la lista activa de su proveedor cuya vigencia cubre la fecha; la orden de compra
 * guarda su propio precio, así que editar una lista no cambia lo ya pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('administrative_price_lists', function (Blueprint $table): void {
            $table->comment('Encabezado de las listas de precios de los proveedores administrativos.');
            $table->id()->comment('Identificador de la lista.');
            $table->foreignId('provider_id')->comment('Proveedor dueño de la lista.')->constrained('providers')->restrictOnDelete();
            $table->string('name', 100)->comment('Nombre de la lista (ej. LISTA 2026).');
            $table->date('valid_from')->comment('Inicio de la vigencia.');
            $table->date('valid_to')->nullable()->comment('Fin de la vigencia; null = sin fecha de fin.');
            $table->string('status', 20)->default('active')->comment('Estado: active o inactive. Dos listas activas del mismo proveedor no cruzan vigencias.');
            $table->auditColumns();

            $table->index(['provider_id', 'status']);
        });

        Schema::create('administrative_price_list_items', function (Blueprint $table): void {
            $table->comment('Precios de los artículos en cada lista (valores antes de IVA).');
            $table->id()->comment('Identificador del ítem.');
            $table->foreignId('price_list_id')->comment('Lista a la que pertenece.')->constrained('administrative_price_lists')->restrictOnDelete();
            $table->foreignId('article_id')->comment('Artículo (una sola vez por lista, sin contar los eliminados).')
                ->constrained('administrative_articles')->restrictOnDelete();
            $table->decimal('unit_price', 14, 2)->comment('Valor unitario antes de IVA, en pesos.');
            $table->decimal('vat_rate', 5, 2)->comment('Tarifa de IVA aplicada, en porcentaje (opciones de la característica vat_rates).');
            $table->auditColumns();

            $table->index(['price_list_id', 'article_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrative_price_list_items');
        Schema::dropIfExists('administrative_price_lists');
    }
};

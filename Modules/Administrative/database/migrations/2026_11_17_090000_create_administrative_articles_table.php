<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de artículos de aseo, papelería y cafetería que piden los empleados en las requisiciones
 * (Administrativo → Artículos). Sin costo ni IVA: el precio vive en las listas de precios por proveedor.
 */
return new class extends Migration
{
    /**
     * Crea administrative_articles.
     *
     * - code y name con unique() en la base: como los eliminados conservan su fila (SoftDeletes), un código o
     *   nombre usado por un artículo eliminado no se puede reutilizar (lo valida antes SaveArticle).
     * - preferred_provider_id con restrictOnDelete: un proveedor con artículos no se puede borrar físicamente
     *   (los proveedores solo se eliminan lógicamente).
     * - stock_quantity inicia en 0 y nunca es negativo (unsigned; RegisterKardexMovement lo impide antes).
     * - max_request_quantity: tope por mes. Ej.: tope 5 en un período bimestral → hasta 10 por requisición.
     */
    public function up(): void
    {
        Schema::create('administrative_articles', function (Blueprint $table): void {
            $table->comment('Artículos de consumo interno (aseo, papelería y cafetería) para requisiciones y órdenes de compra.');
            $table->id()->comment('Identificador del artículo.');
            $table->string('code', 20)->unique()->comment('Consecutivo automático (ej. ART-0001); clave de importación.');
            $table->string('name', 150)->unique()->comment('Nombre en mayúscula, único (incluidos los eliminados).');
            $table->string('brand', 100)->nullable()->comment('Marca de referencia.');
            $table->text('description')->nullable()->comment('Descripción o instrucciones para el solicitante.');
            $table->string('category', 100)->comment('Categoría (ej. Papelería, Aseo, Cafetería), desde la característica supply_article_category.');
            $table->string('unit', 100)->comment('Unidad de entrega con su contenido (ej. CAJA X 20), desde la característica supply_article_unit.');
            $table->foreignId('preferred_provider_id')->comment('Proveedor del artículo: se sugiere en el consolidado y en la orden de compra.')
                ->constrained('providers')->restrictOnDelete();
            $table->boolean('is_stocked')->default(false)->comment('Inventario propio con kardex (se entrega desde existencias).');
            $table->unsignedInteger('stock_quantity')->default(0)->comment('Saldo actual del kardex (lo mantiene RegisterKardexMovement; solo inventario propio).');
            $table->unsignedInteger('min_stock')->nullable()->comment('Stock mínimo: con el saldo en este valor o por debajo, el kardex avisa que hay que reponer.');
            $table->unsignedInteger('max_request_quantity')->nullable()->comment('Cantidad máxima por mes; la requisición la multiplica por los meses del período. null = sin tope.');
            $table->string('image_path')->nullable()->comment('Ruta de la foto en el disco public.');
            $table->json('legacy_ids')->nullable()->comment('Ids del sistema anterior de requisiciones (uso interno: carga del historial).');
            $table->string('status', 20)->default('active')->comment('Estado: active o inactive (inactivo no se ofrece en las requisiciones).');
            $table->auditColumns();
        });
    }

    /** Elimina la tabla (las tablas que la referencian deben eliminarse antes: kardex, listas, requisiciones, OC). */
    public function down(): void
    {
        Schema::dropIfExists('administrative_articles');
    }
};

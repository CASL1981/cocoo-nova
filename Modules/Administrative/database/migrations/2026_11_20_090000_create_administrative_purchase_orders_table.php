<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de compra (formato FO-400-28, paso 10): encabezado, líneas por C.U., las líneas de requisición que cubre
 * cada línea, el historial y las recepciones (de una orden o de una compra por caja menor).
 *
 * Nombres de llaves e índices explícitos: MySQL limita los identificadores a 64 caracteres.
 */
return new class extends Migration
{
    /**
     * Crea seis tablas: órdenes, líneas, fuentes (requisiciones cubiertas), historial, recepciones y líneas de
     * recepción. Las órdenes nunca se eliminan (se anulan), así que no llevan regla de borrado propia.
     *
     * Criterio de las llaves foráneas:
     * - restrictOnDelete hacia proveedor, período, artículo, línea de requisición, orden recibida y línea de orden
     *   recibida: lo comprado y recibido no puede quedar huérfano.
     * - cascadeOnDelete en hijas que solo existen con su padre (líneas, fuentes, historial, líneas de recepción),
     *   p. ej. al quitar una línea del borrador se van sus fuentes.
     * - nullOnDelete en referencias informativas (usuarios que revisan/aprueban/envían, C.U., entrada del kardex).
     *
     * Valores en pesos enteros (unsignedBigInteger), calculados por PurchaseOrderItem::recalculate():
     * subtotal = cantidad × precio (redondeado al peso); IVA por unidad = precio × tarifa / 100 redondeado al peso
     * siguiente; IVA = IVA por unidad × cantidad; total = subtotal + IVA. Ej.: 3 × $1.050,50 al 19 % → subtotal
     * $3.152, IVA por unidad $200, IVA $600, total $3.752. El encabezado suma las líneas.
     */
    public function up(): void
    {
        // Encabezado. provider_name y provider_nit son una foto al crear: cambios posteriores del proveedor no
        // alteran órdenes ya emitidas. number es único pero admite varios vacíos (asignación al aprobar).
        Schema::create('administrative_purchase_orders', function (Blueprint $table): void {
            $table->comment('Órdenes de compra a proveedores administrativos (formato FO-400-28).');
            $table->id()->comment('Identificador de la orden.');
            $table->string('number', 30)->nullable()->unique()->comment('Número visible (prefijo configurable + consecutivo); vacío si se asigna al aprobar y aún no se aprueba.');
            $table->foreignId('provider_id')->comment('Proveedor.')->constrained('providers')->restrictOnDelete();
            $table->string('provider_name', 255)->comment('Nombre o razón social del proveedor al crear la orden.');
            $table->string('provider_nit', 30)->comment('Identificación del proveedor al crear la orden.');
            $table->foreignId('period_id')->nullable()->comment('Período de las requisiciones que cubre; vacío en una orden libre.')
                ->constrained('administrative_periods')->restrictOnDelete();
            $table->string('category', 100)->nullable()->comment('Categoría de los artículos; vacía en una orden libre.');
            $table->string('recipient_group', 20)->nullable()->comment('Grupo de C.U.: headquarters (Oficina Principal) o pharmacies (farmacias y demás); vacío en una orden libre.');
            $table->date('order_date')->comment('Fecha de la orden.');
            $table->string('payment_condition', 100)->nullable()->comment('Condición de pago (de la vinculación administrativa del proveedor).');
            $table->string('payment_term', 100)->nullable()->comment('Plazo de pago (de la vinculación administrativa del proveedor).');
            $table->string('delivery_place', 255)->comment('Sitio de entrega (por defecto el de Datos de la empresa).');
            $table->string('delivery_time', 100)->nullable()->comment('Tiempo de entrega (por defecto el de Datos de la empresa).');
            $table->text('observations')->nullable()->comment('Observaciones de la orden.');
            $table->string('status', 30)->default('draft')
                ->comment('Estado: draft, reviewed, approved, sent, partially_received, received, closed_with_shortages o voided.');
            $table->unsignedBigInteger('subtotal')->default(0)->comment('Subtotal en pesos (sin decimales).');
            $table->unsignedBigInteger('vat_total')->default(0)->comment('IVA en pesos: por unidad, redondeado al peso siguiente.');
            $table->unsignedBigInteger('total')->default(0)->comment('Total en pesos.');
            $table->foreignId('reviewed_by')->nullable()->comment('Quien la revisó.')
                ->constrained('users', indexName: 'admin_po_reviewed_by_foreign')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->comment('Fecha y hora de la revisión.');
            $table->foreignId('approved_by')->nullable()->comment('Quien la aprobó (director del proceso Administrativo o su reemplazo).')
                ->constrained('users', indexName: 'admin_po_approved_by_foreign')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->comment('Fecha y hora de la aprobación.');
            $table->foreignId('sent_by')->nullable()->comment('Quien la envió al proveedor.')
                ->constrained('users', indexName: 'admin_po_sent_by_foreign')->nullOnDelete();
            $table->timestamp('sent_at')->nullable()->comment('Fecha y hora del último envío al proveedor.');
            $table->string('sent_to', 255)->nullable()->comment('Correo al que se envió.');
            $table->text('closing_reason')->nullable()->comment('Motivo al anularla o al cerrarla con faltantes.');
            $table->auditColumns();

            $table->index(['status']);
            // Órdenes generadas desde el consolidado de un período y categoría.
            $table->index(['period_id', 'category'], 'admin_po_period_category_index');
        });

        // Líneas. Falta por recibir = quantity − received_quantity − released_quantity (mínimo 0).
        // Ej.: pidió 10, llegaron 6 y se liberaron 2 → falta 2.
        Schema::create('administrative_purchase_order_items', function (Blueprint $table): void {
            $table->comment('Líneas de la orden de compra: una por C.U. y artículo (o descripción libre).');
            $table->id()->comment('Identificador de la línea.');
            $table->foreignId('purchase_order_id')->comment('Orden de compra.')
                ->constrained('administrative_purchase_orders', indexName: 'admin_po_items_order_foreign')->cascadeOnDelete();
            $table->foreignId('service_point_id')->nullable()->comment('C.U. para el que se compra (una factura por C.U.).')
                ->constrained('service_points', indexName: 'admin_po_items_point_foreign')->nullOnDelete();
            $table->foreignId('article_id')->nullable()->comment('Artículo del catálogo; vacío en una compra libre.')
                ->constrained('administrative_articles', indexName: 'admin_po_items_article_foreign')->restrictOnDelete();
            $table->string('description', 255)->comment('Descripción del artículo tal como sale en la orden.');
            $table->string('unit', 100)->nullable()->comment('Unidad.');
            $table->string('brand', 100)->nullable()->comment('Marca.');
            $table->unsignedInteger('quantity')->comment('Cantidad pedida.');
            $table->decimal('list_price', 14, 2)->nullable()->comment('Precio de la lista vigente al generar la línea (antes de IVA), como referencia.');
            $table->decimal('unit_price', 14, 2)->default(0)->comment('Precio unitario antes de IVA (editable en borrador; 0 = sin precio, impide aprobar).');
            $table->decimal('vat_rate', 5, 2)->default(0)->comment('Tarifa de IVA (%).');
            $table->unsignedBigInteger('unit_vat')->default(0)->comment('IVA por unidad en pesos, redondeado al peso siguiente.');
            $table->unsignedBigInteger('subtotal')->default(0)->comment('Cantidad × precio, redondeado al peso.');
            $table->unsignedBigInteger('vat_amount')->default(0)->comment('IVA por unidad × cantidad.');
            $table->unsignedBigInteger('total')->default(0)->comment('Subtotal + IVA.');
            $table->unsignedInteger('received_quantity')->default(0)->comment('Cantidad recibida del proveedor.');
            $table->unsignedInteger('released_quantity')->default(0)->comment('Faltante liberado: lo que el proveedor no entregará y volvió a Por comprar (por línea o al cerrar con faltantes).');
            $table->string('release_reason', 1000)->nullable()->comment('Motivo del faltante liberado de la línea.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación de la línea.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación de la línea.');
        });

        // Fuentes: reparto de cada línea entre las líneas de requisición que cubre (por número de requisición).
        // Lo pedido y no recibido en órdenes vigentes no se vuelve a pedir (PurchaseOrderRules::unordered()).
        Schema::create('administrative_purchase_order_sources', function (Blueprint $table): void {
            $table->comment('Líneas de requisición que cubre cada línea de la orden de compra (lo de varios empleados de un C.U.).');
            $table->id()->comment('Identificador.');
            $table->foreignId('purchase_order_item_id')->comment('Línea de la orden de compra.')
                ->constrained('administrative_purchase_order_items', indexName: 'admin_po_sources_item_foreign')->cascadeOnDelete();
            $table->foreignId('requisition_item_id')->comment('Línea de la requisición cubierta.')
                ->constrained('administrative_requisition_items', indexName: 'admin_po_sources_req_item_foreign')->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Cantidad pedida para esa línea (al cerrar con faltantes o anular queda en lo recibido).');
            $table->unsignedInteger('received_quantity')->default(0)->comment('Cantidad recibida y asignada a esa línea.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });

        // Historial (PurchaseOrderLog): una fila por acción, con quien la hizo en created_by.
        Schema::create('administrative_purchase_order_logs', function (Blueprint $table): void {
            $table->comment('Historial de acciones de cada orden de compra, con el comentario de quien la hizo.');
            $table->id()->comment('Identificador del registro.');
            $table->foreignId('purchase_order_id')->comment('Orden de compra.')
                ->constrained('administrative_purchase_orders', indexName: 'admin_po_logs_order_foreign')->cascadeOnDelete();
            $table->string('action', 30)->comment('Acción: created, reviewed, approved, returned, sent, received, shortage_released, closed_with_shortages o voided.');
            $table->text('comment')->nullable()->comment('Comentario o motivo.');
            $table->auditColumns();
        });

        // Recepciones (ReceivePurchases): de una orden, o por caja menor (petty_cash = true, sin orden, con un
        // soporte y amount_paid total para varios artículos).
        Schema::create('administrative_purchase_receipts', function (Blueprint $table): void {
            $table->comment('Recepciones de mercancía: de una orden de compra o de una compra por caja menor (sin orden).');
            $table->id()->comment('Identificador de la recepción.');
            $table->foreignId('purchase_order_id')->nullable()->comment('Orden recibida; vacía en una compra por caja menor.')
                ->constrained('administrative_purchase_orders', indexName: 'admin_receipts_order_foreign')->restrictOnDelete();
            $table->boolean('petty_cash')->default(false)->comment('Compra por caja menor (sin orden de compra).');
            $table->date('received_on')->comment('Fecha en que llegó la mercancía.');
            $table->string('document_number', 50)->nullable()->comment('Número de la factura o del recibo.');
            $table->unsignedBigInteger('amount_paid')->nullable()->comment('Valor pagado en pesos (compras por caja menor).');
            $table->text('observations')->nullable()->comment('Observación.');
            $table->auditColumns();
        });

        // Líneas de la recepción: en una orden apuntan a su línea (purchase_order_item_id); en caja menor a la
        // línea de requisición comprada (requisition_item_id).
        Schema::create('administrative_purchase_receipt_items', function (Blueprint $table): void {
            $table->comment('Artículos y cantidades de cada recepción, con la entrada al kardex que generaron.');
            $table->id()->comment('Identificador.');
            $table->foreignId('purchase_receipt_id')->comment('Recepción.')
                ->constrained('administrative_purchase_receipts', indexName: 'admin_receipt_items_receipt_foreign')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->comment('Línea de la orden recibida; vacía en caja menor.')
                ->constrained('administrative_purchase_order_items', indexName: 'admin_receipt_items_po_item_foreign')->restrictOnDelete();
            $table->foreignId('requisition_item_id')->nullable()->comment('Línea de requisición comprada por caja menor.')
                ->constrained('administrative_requisition_items', indexName: 'admin_receipt_items_req_item_foreign')->restrictOnDelete();
            $table->foreignId('article_id')->nullable()->comment('Artículo recibido.')
                ->constrained('administrative_articles', indexName: 'admin_receipt_items_article_foreign')->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Cantidad recibida.');
            $table->foreignId('kardex_movement_id')->nullable()->comment('Entrada al kardex (artículos de inventario propio).')
                ->constrained('administrative_kardex_movements', indexName: 'admin_receipt_items_kardex_foreign')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });
    }

    /** Elimina las tablas en orden inverso de dependencia (primero las hijas). */
    public function down(): void
    {
        Schema::dropIfExists('administrative_purchase_receipt_items');
        Schema::dropIfExists('administrative_purchase_receipts');
        Schema::dropIfExists('administrative_purchase_order_logs');
        Schema::dropIfExists('administrative_purchase_order_sources');
        Schema::dropIfExists('administrative_purchase_order_items');
        Schema::dropIfExists('administrative_purchase_orders');
    }
};

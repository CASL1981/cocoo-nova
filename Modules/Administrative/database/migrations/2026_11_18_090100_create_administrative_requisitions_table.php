<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requisiciones de aseo, papelería y cafetería: una ordinaria por empleado, período y categoría, con sus
 * líneas, el historial de acciones, las prórrogas del plazo de revisión del director (paso 8) y las entregas con
 * su recibido (paso 9).
 */
return new class extends Migration
{
    /**
     * Crea seis tablas: requisiciones, líneas, historial, prórrogas de revisión, entregas y líneas de entrega.
     *
     * Criterio de las llaves foráneas:
     * - restrictOnDelete hacia catálogos y documentos (período, empleado, artículo, requisición entregada): el
     *   historial no se puede perder borrando el padre; esos padres solo se eliminan lógicamente.
     * - cascadeOnDelete en lo que no tiene sentido sin su padre (líneas, historial, prórroga puntual, líneas de
     *   entrega): si el padre se borra físicamente, se van con él.
     * - nullOnDelete en referencias informativas (proceso y sede copiados al crear, quien revisó o recibió, salida
     *   del kardex): el registro se conserva aunque desaparezca la referencia.
     */
    public function up(): void
    {
        // Encabezado. El número visible es REQ- + id con ceros (REQ-00001).
        Schema::create('administrative_requisitions', function (Blueprint $table): void {
            $table->comment('Requisiciones de los empleados por período y categoría.');
            $table->id()->comment('Identificador de la requisición (número visible).');
            $table->foreignId('period_id')->comment('Período de la requisición.')->constrained('administrative_periods')->restrictOnDelete();
            $table->foreignId('user_id')->comment('Empleado que pide.')->constrained('users')->restrictOnDelete();
            $table->string('category', 100)->comment('Categoría de los artículos (opción de supply_article_category).');
            $table->foreignId('process_id')->nullable()->comment('Proceso del empleado al crearla (define el director que revisa).')
                ->constrained('processes')->nullOnDelete();
            $table->foreignId('service_point_id')->nullable()->comment('Sede (C.U.) del empleado al crearla.')
                ->constrained('service_points')->nullOnDelete();
            $table->string('type', 20)->default('ordinary')->comment('Tipo: ordinary (una por empleado, período y categoría) o extraordinary.');
            $table->text('justification')->nullable()->comment('Justificación de la extraordinaria (la escribe Administrativa al habilitarla).');
            $table->string('status', 20)->default('draft')
                ->comment('Estado: draft, submitted, not_submitted (sin enviar al pasar el corte), approved, adjusted, rejected, in_management, partially_delivered, delivered, received, received_with_issue o closed (requisición inicial del sistema anterior).');
            $table->timestamp('submitted_at')->nullable()->comment('Fecha y hora del último envío.');
            $table->timestamp('reopened_at')->nullable()->comment('Devuelta a borrador después del corte: el empleado puede corregirla y reenviarla.');
            $table->foreignId('review_process_id')->nullable()
                ->comment('Proceso cuyo director (o reemplazo) la revisa: el del empleado, o Gerencia si el empleado es el director.')
                ->constrained('processes')->nullOnDelete();
            $table->date('review_deadline_on')->nullable()->comment('Fecha límite de revisión: la del período (o hábiles desde el envío) y las prórrogas.');
            $table->foreignId('reviewed_by')->nullable()->comment('Quien la revisó (director, reemplazo o Administrativa al aprobar por vencimiento).')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->comment('Fecha y hora de la revisión.');
            $table->text('review_comment')->nullable()->comment('Motivo del ajuste (opcional) o del rechazo (obligatorio).');
            $table->boolean('approved_on_expiry')->default(false)->comment('Aprobada tal como se pidió por Administrativa al vencer el plazo de revisión.');
            $table->timestamp('expiry_notified_at')->nullable()->comment('Aviso de plazo vencido enviado (se limpia con cada prórroga).');
            $table->unsignedInteger('legacy_order_id')->nullable()->unique()
                ->comment('Número de la requisición en el sistema anterior (requisiciones iniciales Cerradas del historial de consumo).');
            $table->auditColumns();

            // No es único: la regla "una ordinaria por empleado, período y categoría" excluye las extraordinarias
            // (y las cargadas del sistema anterior), así que la valida RequisitionWorkflow; el índice acelera esa
            // búsqueda.
            $table->index(['period_id', 'user_id', 'category']);
            $table->index(['status']);
            // Bandeja del director: requisiciones de su proceso revisor por estado. Nombre explícito por el límite
            // de 64 caracteres de MySQL (lección 19 de CLAUDE.md).
            $table->index(['review_process_id', 'status'], 'admin_requisitions_review_process_index');
        });

        // Líneas. Cantidades de una línea aprobada (ver RequisitionItem):
        // approved_quantity = stock_quantity + purchase_quantity (se reparten al iniciar la gestión según el saldo
        // disponible del kardex). Ej.: aprobado 10 con saldo disponible 6 → stock 6, compra 4.
        // Entregable = stock_quantity + purchase_received_quantity − delivered_quantity, sin pasar de lo que falta.
        Schema::create('administrative_requisition_items', function (Blueprint $table): void {
            $table->comment('Líneas de la requisición (se borran de verdad mientras está en borrador; sin auditoría propia).');
            $table->id()->comment('Identificador de la línea.');
            $table->foreignId('requisition_id')->comment('Requisición.')->constrained('administrative_requisitions')->cascadeOnDelete();
            $table->foreignId('article_id')->comment('Artículo pedido (de la categoría de la requisición).')
                ->constrained('administrative_articles')->restrictOnDelete();
            $table->unsignedInteger('requested_quantity')->comment('Cantidad pedida (hasta el tope mensual × meses del período).');
            $table->unsignedInteger('approved_quantity')->nullable()->comment('Cantidad aprobada en la revisión (entre 0 y la pedida); vacía sin revisar.');
            $table->string('observations', 255)->nullable()->comment('Observación del empleado (ej. color o motivo).');
            $table->unsignedInteger('stock_quantity')->nullable()->comment('Parte de lo aprobado que sale del inventario (kardex); se congela al iniciar la gestión.');
            $table->unsignedInteger('purchase_quantity')->nullable()->comment('Parte de lo aprobado que se compra (orden de compra, paso 10); se congela al iniciar la gestión.');
            $table->unsignedInteger('purchase_received_quantity')->default(0)->comment('De lo que se compra, lo ya recibido (orden de compra o caja menor): queda listo para entregar.');
            $table->unsignedInteger('delivered_quantity')->default(0)->comment('Cantidad ya entregada al empleado.');
            $table->unsignedInteger('not_delivered_quantity')->default(0)->comment('Cantidad que no se entregará (con motivo).');
            $table->string('not_delivered_reason', 100)->nullable()->comment('Motivo de lo no entregado (opción de requisition_not_delivered_reason).');
            $table->string('delivery_status', 20)->nullable()->comment('Estado de entrega: pending, to_purchase, delivered o not_delivered; vacío antes de la gestión o sin cantidad aprobada.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación de la línea.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación de la línea.');

            // Un artículo una sola vez por requisición (las líneas se borran físicamente, así que un índice único sí
            // sirve). Nombre explícito por el límite de 64 caracteres de MySQL.
            $table->unique(['requisition_id', 'article_id'], 'admin_requisition_items_article_unique');
        });

        // Historial (RequisitionLog): una fila por acción, con quien la hizo en created_by (auditColumns).
        Schema::create('administrative_requisition_logs', function (Blueprint $table): void {
            $table->comment('Historial de acciones de cada requisición, con el comentario de quien la hizo.');
            $table->id()->comment('Identificador del registro.');
            $table->foreignId('requisition_id')->comment('Requisición.')->constrained('administrative_requisitions')->cascadeOnDelete();
            $table->string('action', 30)->comment('Acción: created, extraordinary_enabled, submitted, reverted, marked_not_submitted, approved, adjusted, rejected, extension_granted, approved_on_expiry, management_started, delivered, received, received_with_issue, petty_cash_purchase o imported (cargada del sistema anterior).');
            $table->text('comment')->nullable()->comment('Comentario (obligatorio al devolver a borrador después del corte).');
            $table->auditColumns();
        });

        // Prórrogas (RequisitionReview::extend): solo amplían review_deadline_on de las requisiciones cubiertas.
        Schema::create('administrative_review_extensions', function (Blueprint $table): void {
            $table->comment('Prórrogas del plazo de revisión que otorga Administrativa: por director (proceso revisor) y período o por requisición.');
            $table->id()->comment('Identificador de la prórroga.');
            $table->foreignId('period_id')->comment('Período.')->constrained('administrative_periods')->restrictOnDelete();
            $table->foreignId('review_process_id')->comment('Proceso revisor (su director o reemplazo).')->constrained('processes')->restrictOnDelete();
            $table->foreignId('requisition_id')->nullable()->comment('Requisición puntual; vacía = todas las pendientes del director en el período.')
                ->constrained('administrative_requisitions')->cascadeOnDelete();
            $table->string('reason', 100)->comment('Novedad (opción de review_extension_reason: incapacidad, permiso, reuniones…).');
            $table->text('observations')->comment('Observación de Administrativa.');
            $table->date('ends_on')->comment('Nueva fecha límite de revisión.');
            $table->auditColumns();

            $table->index(['period_id', 'review_process_id'], 'admin_review_extensions_period_process_index');
        });

        // Entregas (RequisitionDeliveries). El índice (requisition_id, received_at) busca rápido las entregas sin
        // recibido, que bloquean crear y enviar nuevas requisiciones del empleado.
        Schema::create('administrative_deliveries', function (Blueprint $table): void {
            $table->comment('Entregas de una requisición al empleado y su recibido (paso 9).');
            $table->id()->comment('Identificador de la entrega.');
            $table->foreignId('requisition_id')->comment('Requisición entregada.')->constrained('administrative_requisitions')->restrictOnDelete();
            $table->date('delivered_on')->comment('Fecha de la entrega (despacho).');
            $table->text('observations')->nullable()->comment('Observación de quien entrega (ej. transporte o guía).');
            $table->timestamp('received_at')->nullable()->comment('Fecha y hora del recibido; vacía = sin confirmar (bloquea nuevas requisiciones del empleado).');
            $table->foreignId('received_by')->nullable()->comment('Quien confirmó el recibido (el empleado o Administrativa por él).')
                ->constrained('users')->nullOnDelete();
            $table->boolean('received_on_behalf')->default(false)->comment('El recibido lo registró Administrativa por el empleado.');
            $table->string('receipt_issue', 100)->nullable()->comment('Novedad del recibido (opción de requisition_receipt_issue); vacía = recibido conforme.');
            $table->text('receipt_observations')->nullable()->comment('Observación del recibido (obligatoria con novedad o si lo registra Administrativa).');
            $table->auditColumns();

            $table->index(['requisition_id', 'received_at']);
        });

        // Líneas de cada entrega; kardex_movement_id solo se llena en artículos de inventario propio (is_stocked).
        Schema::create('administrative_delivery_items', function (Blueprint $table): void {
            $table->comment('Artículos y cantidades de cada entrega (sin auditoría propia: la lleva la entrega).');
            $table->id()->comment('Identificador de la línea de la entrega.');
            $table->foreignId('delivery_id')->comment('Entrega.')->constrained('administrative_deliveries')->cascadeOnDelete();
            $table->foreignId('requisition_item_id')->comment('Línea de la requisición entregada.')->constrained('administrative_requisition_items')->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Cantidad entregada.');
            $table->foreignId('kardex_movement_id')->nullable()->comment('Salida del kardex que generó (artículos de inventario propio).')
                ->constrained('administrative_kardex_movements')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
        });
    }

    /** Elimina las tablas en orden inverso de dependencia (primero las hijas). */
    public function down(): void
    {
        Schema::dropIfExists('administrative_delivery_items');
        Schema::dropIfExists('administrative_deliveries');
        Schema::dropIfExists('administrative_review_extensions');
        Schema::dropIfExists('administrative_requisition_logs');
        Schema::dropIfExists('administrative_requisition_items');
        Schema::dropIfExists('administrative_requisitions');
    }
};

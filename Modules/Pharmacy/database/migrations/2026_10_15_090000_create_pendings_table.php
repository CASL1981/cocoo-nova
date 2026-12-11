<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Encabezado de los pendientes de farmacia (Farmacia → Pendientes, slug pendings, modelo Pending). Sus ítems
 * están en pharmacy_pending_items.
 */
return new class extends Migration
{
    /**
     * Crea pharmacy_pendings.
     *
     * - type: valores de PendingType (PD, RQ, MI); status: PendingStatus (active = Activo, finished = Terminado).
     * - category, eps, contracting_modality e invoicing_method guardan el TEXTO de la opción de Características
     *   (no FK): el pendiente conserva lo elegido aunque la opción cambie o se elimine.
     * - destination_id y user_id con restrictOnDelete: una sede o un usuario con pendientes no se borran físicamente.
     * - Permisos (PendingPolicy): editar, eliminar y terminar exigen que el destino sea la sede del usuario,
     *   salvo Oficina Principal (código 1), que abarca todas.
     */
    public function up(): void
    {
        Schema::create('pharmacy_pendings', function (Blueprint $table): void {
            $table->id()->comment('Identificador del pendiente.');
            $table->string('type', 2)->comment('Tipo de solicitud: PD = Pedido, RQ = Requisición, MI = Mensaje interno.');
            $table->string('category', 150)->comment('Categoría del pendiente (texto de la característica pending_category).');
            $table->foreignId('destination_id')->comment('Sede destino; la sede código 1 (Oficina Principal) indica que abarca varias sedes.')
                ->constrained('service_points')->restrictOnDelete();
            $table->string('reason')->nullable()->comment('Motivo corto de la solicitud.');
            $table->string('duration', 150)->nullable()->comment('Duración de la solicitud, en texto libre.');
            $table->text('observations')->nullable()->comment('Observaciones generales de la solicitud.');
            $table->string('eps', 150)->nullable()->comment('EPS asociada (texto de la característica eps, no FK).');
            $table->string('contracting_modality', 150)->nullable()->comment('Modalidad de contratación (texto de la característica contracting_modality, no FK).');
            $table->string('invoicing_method', 150)->nullable()->comment('Forma de facturación (texto de la característica invoicing_method, no FK).');
            $table->foreignId('user_id')->comment('Funcionario solicitante; es quien puede terminar la solicitud sin permiso adicional.')
                ->constrained('users')->restrictOnDelete();
            $table->string('manager', 150)->nullable()->comment('Persona externa que autoriza la solicitud.');
            $table->string('status', 20)->default('active')->comment('Activo mientras farmacia la arma; Terminado bloquea la edición de farmacia.');

            $table->auditColumns();

            // Consulta frecuente: pendientes por sede y estado (preferencia de visualización del usuario).
            $table->index(['destination_id', 'status']);

            $table->comment('Encabezado de pendientes de farmacia (pedidos, requisiciones y mensajes internos).');
        });
    }

    /**
     * Elimina la tabla de pendientes (antes deben eliminarse sus ítems).
     */
    public function down(): void
    {
        Schema::dropIfExists('pharmacy_pendings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enlaces para que el proveedor diligencie y firme la actualización anual del FO-300-01 sin usuario de la
 * aplicación (decisiones del 2026-12-11). Un usuario interno envía el enlace al correo del proveedor; el
 * proveedor lo abre, confirma su identidad con un código de 6 dígitos enviado al mismo correo, diligencia la
 * versión en Borrador y la firma. La versión sigue en Borrador para que el usuario interno la revise y la envíe
 * a verificación.
 *
 * Seguridad: del enlace solo se guarda la huella SHA-256 (token_hash) y del código su hash (Hash::make); ninguno
 * se guarda en claro. La escribe solo App\Actions\Providers\ProviderFormInvitations.
 */
return new class extends Migration
{
    /**
     * Crea provider_form_invitations.
     *
     * - provider_linkage_id: vinculación desde la que se envió (proceso que recibe el aviso al terminar).
     * - token_hash único: el enlace se busca por la huella del token recibido en la URL.
     * - code_*: código vigente (uno a la vez); code_attempts cuenta los intentos fallidos de ese código.
     * - completed_*: evidencia del envío y la firma del proveedor (la firma queda en electronic_signatures).
     */
    public function up(): void
    {
        Schema::create('provider_form_invitations', function (Blueprint $table): void {
            $table->comment('Enlaces enviados al proveedor para diligenciar y firmar la actualización del FO-300-01 sin usuario.');
            $table->id()->comment('Identificador del enlace.');
            $table->foreignId('provider_version_id')->comment('Versión en Borrador (actualización anual) que diligencia el proveedor.')
                ->constrained('provider_versions')->cascadeOnDelete();
            $table->foreignId('provider_linkage_id')->comment('Vinculación desde la que se envió el enlace.')
                ->constrained('provider_linkages')->cascadeOnDelete();
            $table->string('email', 255)->comment('Correo del proveedor al que se envió el enlace y llegan los códigos.');
            $table->char('token_hash', 64)->unique()->comment('Huella SHA-256 del token secreto del enlace (el token no se guarda).');
            $table->timestamp('expires_at')->comment('Fecha y hora en que el enlace deja de funcionar.');
            $table->foreignId('sent_by')->nullable()->comment('Usuario que envió el enlace (recibe el aviso al terminar).')
                ->constrained('users')->nullOnDelete();
            $table->string('code_hash', 255)->nullable()->comment('Hash del código de 6 dígitos vigente (null = sin código pendiente).');
            $table->timestamp('code_expires_at')->nullable()->comment('Vencimiento del código vigente.');
            $table->unsignedTinyInteger('code_attempts')->default(0)->comment('Intentos fallidos del código vigente.');
            $table->timestamp('opened_at')->nullable()->comment('Primera vez que el proveedor confirmó su identidad con el código.');
            $table->timestamp('completed_at')->nullable()->comment('Fecha y hora en que el proveedor firmó y envió el formato.');
            $table->string('completed_ip', 45)->nullable()->comment('Dirección IP desde la que el proveedor firmó.');
            $table->string('completed_user_agent', 255)->nullable()->comment('Navegador desde el que el proveedor firmó.');
            $table->timestamp('revoked_at')->nullable()->comment('Fecha en que se anuló el enlace (anulado o reemplazado por un reenvío).');
            $table->auditColumns();
            $table->index(['provider_version_id', 'completed_at'], 'provider_form_invitations_version_index');
        });
    }

    /** Elimina la tabla de enlaces. */
    public function down(): void
    {
        Schema::dropIfExists('provider_form_invitations');
    }
};

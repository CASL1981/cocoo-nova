<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firmas electrónicas (Ley 527 de 1999 y Decreto 2364 de 2012) hechas en el sistema: el usuario
 * se reautentica con su contraseña y queda esta evidencia. Es genérica (documento polimórfico) para
 * reutilizarla en requisiciones y órdenes de compra.
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): la evidencia no se edita ni se elimina;
 * cuando un documento se devuelve a Borrador sus firmas se anulan con voided_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('electronic_signatures', function (Blueprint $table): void {
            $table->comment('Evidencia de cada firma electrónica hecha en el sistema con reautenticación por contraseña.');
            $table->id()->comment('Identificador de la firma.');
            $table->string('signable_type')->comment('Clase del documento firmado (ej. App\Models\ProviderVersion).');
            $table->unsignedBigInteger('signable_id')->comment('Identificador del documento firmado.');
            $table->string('step', 40)->comment('Paso firmado: submit, verify, compliance, approval_administrative, approval_commercial, management, purchase_order_review o purchase_order_approval.');
            $table->foreignId('user_id')->nullable()->comment('Usuario que firmó.')->constrained('users')->nullOnDelete();
            $table->string('signer_name', 255)->comment('Nombre completo del firmante al momento de firmar.');
            $table->string('signer_identification', 30)->comment('Identificación del firmante al momento de firmar.');
            $table->string('signer_position', 150)->nullable()->comment('Cargo del firmante al momento de firmar.');
            $table->timestamp('signed_at')->comment('Fecha y hora de la firma.');
            $table->string('ip_address', 45)->nullable()->comment('Dirección IP desde la que se firmó.');
            $table->string('user_agent', 255)->nullable()->comment('Navegador desde el que se firmó.');
            $table->char('document_hash', 64)->comment('Huella SHA-256 del contenido del documento al firmar (detecta cambios posteriores).');
            $table->string('verification_code', 9)->unique()->comment('Código de verificación impreso en el PDF (ej. F3K9-7QPM).');
            $table->timestamp('voided_at')->nullable()->comment('Fecha en que la firma se anuló porque el documento volvió a Borrador.');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación del registro.');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de la última modificación.');
            $table->index(['signable_type', 'signable_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_signatures');
    }
};

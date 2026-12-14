<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firmas electrónicas (Ley 527 de 1999 y Decreto 2364 de 2012) hechas en el sistema: el usuario
 * se reautentica con su contraseña y queda esta evidencia. Es genérica (documento polimórfico): hoy la
 * usan ProviderVersion (FO-300-01) y PurchaseOrder (si su parámetro de firma está activo); cualquier
 * documento que implemente Signable puede reutilizarla.
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): la evidencia no se edita ni se elimina;
 * cuando un documento se devuelve a Borrador sus firmas se anulan con voided_at.
 */
return new class extends Migration
{
    /**
     * Crea electronic_signatures (la escribe solo RecordElectronicSignature).
     *
     * - user_id con nullOnDelete: si el usuario se borra físicamente la evidencia se conserva, porque nombre,
     *   identificación y cargo quedaron copiados en signer_* al momento de firmar.
     * - document_hash: SHA-256 en hexadecimal (64 caracteres) de Signable::signatureContent(); al consultar
     *   la firma se recalcula y, si difiere, el documento cambió después de firmado.
     * - verification_code: 9 caracteres = 8 al azar + un guion (XXXX-XXXX), sin caracteres confundibles
     *   (sin I, L, O, 0 ni 1); único para que la consulta por código devuelva una sola firma.
     * - Índice (signable_type, signable_id, step): buscar las firmas de un documento y de un paso.
     */
    public function up(): void
    {
        Schema::create('electronic_signatures', function (Blueprint $table): void {
            $table->comment('Evidencia de cada firma electrónica hecha en el sistema con reautenticación por contraseña.');
            $table->id()->comment('Identificador de la firma.');
            $table->string('signable_type')->comment('Clase del documento firmado (ej. App\Models\ProviderVersion).');
            $table->unsignedBigInteger('signable_id')->comment('Identificador del documento firmado.');
            $table->string('step', 40)->comment('Paso firmado: provider (firma del proveedor desde el enlace), submit, verify, compliance, approval_administrative, approval_commercial, management, purchase_order_review o purchase_order_approval.');
            $table->foreignId('user_id')->nullable()->comment('Usuario que firmó (null = el proveedor, desde el enlace de actualización).')->constrained('users')->nullOnDelete();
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

    /**
     * Elimina la tabla de evidencias de firma.
     */
    public function down(): void
    {
        Schema::dropIfExists('electronic_signatures');
    }
};

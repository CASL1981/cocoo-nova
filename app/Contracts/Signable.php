<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\ElectronicSignature;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Documento que se firma electrónicamente en el sistema (hoy ProviderVersion y PurchaseOrder;
 * más adelante otros documentos como las requisiciones).
 *
 * Las firmas se registran con RecordElectronicSignature y se guardan en electronic_signatures
 * (relación polimórfica signable_type / signable_id).
 */
interface Signable
{
    /**
     * Contenido que la firma respalda. Su huella SHA-256 se guarda al firmar: si el contenido
     * cambia después, la firma deja de corresponder al documento.
     *
     * Debe incluir solo lo que el firmante respalda y excluir lo que cambia sin una nueva firma
     * (ej. estados, números asignados después o cantidades recibidas); si no, toda firma aparecería
     * como "documento cambiado" en la consulta de verificación.
     *
     * @return array<string, mixed>
     */
    public function signatureContent(): array;

    /** Descripción corta del documento para la consulta de firmas (ej. "FO-300-37 · ACME SAS · versión 1"). */
    public function signatureDescription(): string;

    /**
     * Todas las firmas del documento, vigentes y anuladas (morphMany a electronic_signatures).
     *
     * @return MorphMany<ElectronicSignature, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function signatures(): MorphMany;
}

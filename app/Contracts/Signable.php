<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\ElectronicSignature;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Documento que se firma electrónicamente en el sistema (ProviderVersion; más adelante
 * requisiciones y órdenes de compra).
 */
interface Signable
{
    /**
     * Contenido que la firma respalda. Su huella SHA-256 se guarda al firmar: si el contenido
     * cambia después, la firma deja de corresponder al documento.
     *
     * @return array<string, mixed>
     */
    public function signatureContent(): array;

    /** Descripción corta del documento para la consulta de firmas (ej. "FO-300-37 · ACME SAS · versión 1"). */
    public function signatureDescription(): string;

    /** @return MorphMany<ElectronicSignature, covariant \Illuminate\Database\Eloquent\Model> */
    public function signatures(): MorphMany;
}

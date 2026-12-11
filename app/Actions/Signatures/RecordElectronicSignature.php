<?php

declare(strict_types=1);

namespace App\Actions\Signatures;

use App\Contracts\Signable;
use App\Enums\SignatureStep;
use App\Models\ElectronicSignature;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Punto único para registrar y anular la evidencia de las firmas electrónicas.
 *
 * Se llama desde las Actions de cada documento (ej. ProviderWorkflow) dentro de su transacción,
 * después de que la pantalla reautenticó al usuario con su contraseña (SignsElectronically).
 */
final class RecordElectronicSignature
{
    /**
     * Caracteres del código de verificación: sin 0/O, 1/I/L para leerlo sin confusiones.
     * Son 23 letras + 8 dígitos (2 a 9) = 31 caracteres.
     */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Registra la firma de un paso. Una firma anterior vigente del mismo paso se anula (ej. un
     * director que vuelve a aprobar su vinculación sobre la versión vigente).
     *
     * Evidencia que se guarda: nombre, identificación y cargo del firmante copiados en ese momento
     * (si luego cambian en Usuarios, la firma conserva los de la fecha), fecha y hora, IP, navegador
     * (recortado a 250 caracteres sin sufijo), la huella SHA-256 de Signable::signatureContent()
     * (ver ElectronicSignature::hashContent()) y un código de verificación único XXXX-XXXX.
     *
     * No valida la contraseña: eso ya lo hizo la pantalla con SignsElectronically.
     *
     * @return ElectronicSignature La firma creada.
     */
    public function execute(Model&Signable $document, SignatureStep $step, User $signer): ElectronicSignature
    {
        $document->signatures()->where('step', $step)->whereNull('voided_at')->update(['voided_at' => now()]);

        return $document->signatures()->create([
            'step' => $step,
            'user_id' => $signer->id,
            'signer_name' => $signer->fullName(),
            'signer_identification' => $signer->identification,
            'signer_position' => $signer->positionName(),
            'signed_at' => now(),
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
            'document_hash' => ElectronicSignature::hashContent($document->signatureContent()),
            'verification_code' => $this->uniqueCode(),
        ]);
    }

    /** Anula las firmas vigentes del documento (vuelve a Borrador o se corrige un rechazo). */
    public function voidAll(Model&Signable $document): void
    {
        $document->signatures()->whereNull('voided_at')->update(['voided_at' => now()]);
    }

    /**
     * Código XXXX-XXXX único (31^8 combinaciones).
     *
     * Toma 8 caracteres al azar de CODE_ALPHABET con random_int (aleatorio criptográfico), los parte
     * en dos bloques de 4 con guion (ej. "K7MP-3QXH") y repite si el código ya existe en
     * electronic_signatures. 31^8 ≈ 852 mil millones de combinaciones, así que la repetición es rarísima.
     */
    private function uniqueCode(): string
    {
        do {
            $characters = collect(range(1, 8))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->join('');
            $code = substr($characters, 0, 4).'-'.substr($characters, 4);
        } while (ElectronicSignature::query()->where('verification_code', $code)->exists());

        return $code;
    }
}

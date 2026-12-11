<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Signable;
use App\Enums\SignatureStep;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Evidencia de una firma electrónica hecha en el sistema (Ley 527 de 1999, Decreto 2364 de 2012):
 * quién firmó (nombre, identificación y cargo copiados al firmar), qué paso, cuándo, desde dónde,
 * la huella SHA-256 del contenido firmado y el código de verificación impreso en el PDF.
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): la evidencia no se edita ni se elimina;
 * si el documento vuelve a Borrador, la firma se anula con voided_at.
 *
 * Tabla: electronic_signatures. Se crea solo con RecordElectronicSignature.
 *
 * @property int $id
 * @property string $signable_type Clase del documento firmado (relación polimórfica).
 * @property int $signable_id Id del documento firmado.
 * @property SignatureStep $step Paso del flujo que se firmó (ej. envío, verificación, aprobación).
 * @property int|null $user_id Usuario que firmó.
 * @property string $signer_name Nombre completo del firmante copiado al firmar.
 * @property string $signer_identification Cédula del firmante copiada al firmar.
 * @property string|null $signer_position Cargo del firmante al firmar (null si no tenía cargo).
 * @property CarbonImmutable $signed_at Fecha y hora de la firma.
 * @property string|null $ip_address IP desde la que se firmó.
 * @property string|null $user_agent Navegador, recortado a 250 caracteres.
 * @property string $document_hash Huella SHA-256 (64 caracteres hexadecimales) del contenido firmado.
 * @property string $verification_code Código XXXX-XXXX impreso en el PDF y usado en la consulta de firmas.
 * @property CarbonImmutable|null $voided_at Fecha de anulación; null = firma vigente.
 * @property-read (Model&Signable)|null $signable
 */
final class ElectronicSignature extends Model
{
    protected $fillable = [
        'signable_type', 'signable_id', 'step', 'user_id', 'signer_name', 'signer_identification', 'signer_position',
        'signed_at', 'ip_address', 'user_agent', 'document_hash', 'verification_code', 'voided_at',
    ];

    protected function casts(): array
    {
        return [
            'step' => SignatureStep::class,
            'signed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Documento firmado (ProviderVersion, PurchaseOrder…).
     *
     * @return MorphTo<Model, $this>
     */
    public function signable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Usuario que firmó (para mostrar nombre y cargo usar las columnas copiadas signer_*).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Firmas vigentes (no anuladas).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    /** Indica si la firma fue anulada (el documento volvió a Borrador, se corrigió o se volvió a firmar el paso). */
    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * El documento conserva exactamente el contenido que se firmó.
     *
     * Recalcula la huella del contenido actual del documento y la compara con la guardada
     * (hash_equals: comparación en tiempo constante). Devuelve false si el documento ya no existe
     * o si algo del contenido firmado cambió ("documento cambiado" en la consulta de firmas).
     */
    public function matchesDocument(): bool
    {
        $signable = $this->signable;

        return $signable !== null && hash_equals($this->document_hash, self::hashContent($signable->signatureContent()));
    }

    /**
     * Huella SHA-256 de un contenido, independiente del orden de las llaves.
     *
     * Cálculo: 1) ordena las llaves alfabéticamente en todos los niveles (sortKeys); 2) lo convierte a
     * JSON sin escapar tildes ni barras (así "Bogotá" y "a/b" se codifican igual siempre); 3) aplica
     * SHA-256 y devuelve 64 caracteres hexadecimales. Ej.: ['b' => 1, 'a' => 2] y ['a' => 2, 'b' => 1]
     * producen la misma huella; cambiar cualquier valor produce otra completamente distinta.
     *
     * @param  array<string, mixed>  $content  Contenido de Signable::signatureContent().
     */
    public static function hashContent(array $content): string
    {
        return hash('sha256', (string) json_encode(self::sortKeys($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Ordena recursivamente las llaves del arreglo (también las de los arreglos anidados) para que la
     * huella no dependa del orden en que se armó el contenido. En listas (llaves 0, 1, 2…) el orden se conserva.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        ksort($value);

        return array_map(fn ($item) => is_array($item) ? self::sortKeys($item) : $item, $value);
    }
}

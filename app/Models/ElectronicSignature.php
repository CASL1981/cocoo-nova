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
 * @property int $id
 * @property string $signable_type
 * @property int $signable_id
 * @property SignatureStep $step
 * @property int|null $user_id
 * @property string $signer_name
 * @property string $signer_identification
 * @property string|null $signer_position
 * @property CarbonImmutable $signed_at
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string $document_hash
 * @property string $verification_code
 * @property CarbonImmutable|null $voided_at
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

    /** @return MorphTo<Model, $this> */
    public function signable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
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

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** El documento conserva exactamente el contenido que se firmó. */
    public function matchesDocument(): bool
    {
        $signable = $this->signable;

        return $signable !== null && hash_equals($this->document_hash, self::hashContent($signable->signatureContent()));
    }

    /**
     * Huella SHA-256 de un contenido, independiente del orden de las llaves.
     *
     * @param  array<string, mixed>  $content
     */
    public static function hashContent(array $content): string
    {
        return hash('sha256', (string) json_encode(self::sortKeys($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        ksort($value);

        return array_map(fn ($item) => is_array($item) ? self::sortKeys($item) : $item, $value);
    }
}

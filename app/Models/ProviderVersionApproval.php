<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProviderScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Firma de aprobación de una versión por proceso (vinculación administrativa o comercial).
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): es en sí misma un registro de
 * auditoría (quién y cuándo) y no se edita a mano. "Devolver" a Borrador y "Corregir FO-300-01"
 * la eliminan; ProviderWorkflow::approve la reemplaza (updateOrCreate por proceso) cuando el director
 * vuelve a aprobar una vinculación nueva sobre la versión vigente. (Comentario corregido: antes
 * decía que nunca se edita ni elimina.) La evidencia legal de la firma está en ElectronicSignature.
 *
 * Tabla: provider_version_approvals; una fila por versión y proceso.
 *
 * @property int $id
 * @property int $provider_version_id
 * @property ProviderScope $scope Proceso cuya vinculación se aprobó (administrative o commercial).
 * @property int|null $user_id Director o reemplazo que aprobó.
 * @property string|null $user_position Nombre del cargo del aprobador al firmar.
 * @property CarbonImmutable $approved_at
 * @property string|null $observations Observaciones opcionales del aprobador.
 */
final class ProviderVersionApproval extends Model
{
    protected $fillable = ['provider_version_id', 'scope', 'user_id', 'user_position', 'approved_at', 'observations'];

    protected function casts(): array
    {
        return [
            'scope' => ProviderScope::class,
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Versión aprobada.
     *
     * @return BelongsTo<ProviderVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProviderVersion::class, 'provider_version_id');
    }

    /**
     * Usuario que aprobó.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

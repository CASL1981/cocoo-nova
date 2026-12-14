<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProviderInvitationStatus;
use App\Enums\ProviderVersionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ProviderFormInvitationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Enlace para que el proveedor diligencie y firme la actualización anual del FO-300-01 sin usuario de la
 * aplicación (decisiones del 2026-12-11). Tabla provider_form_invitations; la escribe solo
 * App\Actions\Providers\ProviderFormInvitations.
 *
 * Reglas: vence a los VALIDITY_DAYS días; el código de identidad vale CODE_MINUTES minutos y admite
 * CODE_ATTEMPTS intentos; un reenvío anula el enlace anterior de la misma versión; al firmar deja de funcionar.
 *
 * @property int $id
 * @property int $provider_version_id
 * @property int $provider_linkage_id
 * @property string $email
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property int|null $sent_by
 * @property string|null $code_hash
 * @property CarbonImmutable|null $code_expires_at
 * @property int $code_attempts
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $completed_ip
 * @property string|null $completed_user_agent
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 * @property-read ProviderVersion $version
 * @property-read ProviderLinkage $linkage
 * @property-read User|null $sender
 */
final class ProviderFormInvitation extends Model
{
    /** @use HasFactory<ProviderFormInvitationFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    /** Días de vigencia del enlace (especificación confirmada el 2026-12-11). */
    public const VALIDITY_DAYS = 15;

    /** Minutos de vigencia del código de 6 dígitos. */
    public const CODE_MINUTES = 10;

    /** Intentos fallidos permitidos por código; agotados, hay que pedir otro. */
    public const CODE_ATTEMPTS = 5;

    /** Códigos que se pueden pedir por hora y enlace. */
    public const CODES_PER_HOUR = 3;

    protected $table = 'provider_form_invitations';

    protected $fillable = [
        'provider_version_id', 'provider_linkage_id', 'email', 'token_hash', 'expires_at', 'sent_by',
        'code_hash', 'code_expires_at', 'code_attempts', 'opened_at', 'completed_at', 'completed_ip',
        'completed_user_agent', 'revoked_at',
    ];

    // El hash del código nunca sale en arreglos ni JSON.
    protected $hidden = ['token_hash', 'code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'code_expires_at' => 'datetime',
            'code_attempts' => 'integer',
            'opened_at' => 'datetime',
            'completed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** Huella SHA-256 con la que se guarda y se busca el token del enlace (el token tiene 64 caracteres al azar). */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Enlace del token (null si no existe). Solo busca por la huella, nunca por el token en claro. */
    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', self::hashToken($token))->first();
    }

    /**
     * Estado calculado, en este orden: firmado → anulado → vencido (por fecha o porque la versión ya no está en
     * Borrador) → abierto (confirmó el código alguna vez) → enviado.
     */
    public function status(): ProviderInvitationStatus
    {
        return match (true) {
            $this->completed_at !== null => ProviderInvitationStatus::Completed,
            $this->revoked_at !== null => ProviderInvitationStatus::Revoked,
            $this->expires_at->isPast(), $this->version->status !== ProviderVersionStatus::Draft => ProviderInvitationStatus::Expired,
            $this->opened_at !== null => ProviderInvitationStatus::Opened,
            default => ProviderInvitationStatus::Sent,
        };
    }

    /** El enlace sirve para entrar y diligenciar. */
    public function isUsable(): bool
    {
        return $this->status()->isUsable();
    }

    /** Correo con la parte local oculta para mostrarlo en la página pública (ej. "ve***@empresa.com"). */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('*', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }

    /** @return BelongsTo<ProviderVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProviderVersion::class, 'provider_version_id');
    }

    /** @return BelongsTo<ProviderLinkage, $this> */
    public function linkage(): BelongsTo
    {
        return $this->belongsTo(ProviderLinkage::class, 'provider_linkage_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}

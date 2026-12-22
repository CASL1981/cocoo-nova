<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Sales\App\Enums\CustomerInvitationStatus;
use Modules\Sales\App\Enums\CustomerVersionStatus;
use Modules\Sales\Database\Factories\CustomerFormInvitationFactory;

/**
 * Enlace para que el cliente diligencie y firme su formato de vinculación (FO-300-14 / FO-300-36) sin usuario de la
 * aplicación (fase 3, 2026-12-22). Tabla sales_customer_form_invitations; la escribe solo
 * Modules\Sales\App\Actions\CustomerFormInvitations.
 *
 * Reglas: vence a los VALIDITY_DAYS días; el código de identidad vale CODE_MINUTES minutos y admite CODE_ATTEMPTS
 * intentos; un reenvío anula el enlace anterior de la misma versión; al firmar deja de funcionar.
 *
 * @property int $id
 * @property int $customer_version_id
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
 * @property-read CustomerVersion $version
 * @property-read User|null $sender
 */
final class CustomerFormInvitation extends Model
{
    /** @use HasFactory<CustomerFormInvitationFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    /** Días de vigencia del enlace (igual que el de proveedores). */
    public const VALIDITY_DAYS = 15;

    /** Minutos de vigencia del código de 6 dígitos. */
    public const CODE_MINUTES = 10;

    /** Intentos fallidos permitidos por código; agotados, hay que pedir otro. */
    public const CODE_ATTEMPTS = 5;

    /** Códigos que se pueden pedir por hora y enlace. */
    public const CODES_PER_HOUR = 3;

    protected $table = 'sales_customer_form_invitations';

    protected $fillable = [
        'customer_version_id', 'email', 'token_hash', 'expires_at', 'sent_by', 'code_hash', 'code_expires_at',
        'code_attempts', 'opened_at', 'completed_at', 'completed_ip', 'completed_user_agent', 'revoked_at',
    ];

    // Las huellas del token y del código nunca salen en arreglos ni JSON.
    protected $hidden = ['token_hash', 'code_hash'];

    protected static function newFactory(): CustomerFormInvitationFactory
    {
        return CustomerFormInvitationFactory::new();
    }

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
    public function status(): CustomerInvitationStatus
    {
        return match (true) {
            $this->completed_at !== null => CustomerInvitationStatus::Completed,
            $this->revoked_at !== null => CustomerInvitationStatus::Revoked,
            $this->expires_at->isPast(), $this->version->status !== CustomerVersionStatus::Draft => CustomerInvitationStatus::Expired,
            $this->opened_at !== null => CustomerInvitationStatus::Opened,
            default => CustomerInvitationStatus::Sent,
        };
    }

    /** El enlace sirve para entrar y diligenciar. */
    public function isUsable(): bool
    {
        return $this->status()->isUsable();
    }

    /** Correo con la parte local oculta para mostrarlo en la página pública (ej. "co***@cliente.com"). */
    public function maskedEmail(): string
    {
        [$local, $domain] = array_pad(explode('@', $this->email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('*', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }

    /** @return BelongsTo<CustomerVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CustomerVersion::class, 'customer_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}

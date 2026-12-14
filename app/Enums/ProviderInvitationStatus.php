<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de un enlace del proveedor para la actualización del FO-300-01 (calculado, no se guarda):
 * ProviderFormInvitation::status() lo deduce de sus fechas.
 */
enum ProviderInvitationStatus: string
{
    use HasLabelOptions;

    // Enviado: el proveedor aún no confirmó su identidad con el código.
    case Sent = 'sent';
    // Abierto: el proveedor entró con el código y está diligenciando.
    case Opened = 'opened';
    // Firmado: el proveedor firmó y envió el formato (el enlace ya no funciona).
    case Completed = 'completed';
    // Vencido: pasaron los días de vigencia sin firmar.
    case Expired = 'expired';
    // Anulado: lo anuló un usuario o lo reemplazó un reenvío.
    case Revoked = 'revoked';

    /** Texto del estado en el detalle del proveedor. */
    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Enviado al proveedor',
            self::Opened => 'En diligenciamiento por el proveedor',
            self::Completed => 'Diligenciado y firmado por el proveedor',
            self::Expired => 'Enlace vencido',
            self::Revoked => 'Enlace anulado',
        };
    }

    /** Clase del aviso (alert) del detalle. */
    public function alertClass(): string
    {
        return match ($this) {
            self::Sent, self::Opened => 'alert-info',
            self::Completed => 'alert-success',
            self::Expired, self::Revoked => 'alert-secondary',
        };
    }

    /** El enlace sigue sirviendo para entrar (enviado o abierto). */
    public function isUsable(): bool
    {
        return $this === self::Sent || $this === self::Opened;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado del enlace del cliente para diligenciar su formato (calculado, no se guarda): CustomerFormInvitation::status()
 * lo deduce de sus fechas y del estado de la versión.
 */
enum CustomerInvitationStatus: string
{
    use HasLabelOptions;

    // Enviado: el cliente aún no confirmó su identidad con el código.
    case Sent = 'sent';
    // Abierto: el cliente entró con el código y está diligenciando.
    case Opened = 'opened';
    // Firmado: el cliente firmó y envió el formato (el enlace ya no funciona).
    case Completed = 'completed';
    // Vencido: pasaron los días de vigencia sin firmar, o el formato salió de Borrador.
    case Expired = 'expired';
    // Anulado: lo anuló un usuario o lo reemplazó un reenvío.
    case Revoked = 'revoked';

    /** Texto del estado en el detalle del cliente. */
    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Enviado al cliente',
            self::Opened => 'En diligenciamiento por el cliente',
            self::Completed => 'Diligenciado y firmado por el cliente',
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

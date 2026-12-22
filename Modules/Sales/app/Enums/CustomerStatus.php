<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado comercial del cliente (sales_customers.status).
 *
 * Nace Pendiente con su primer formato en Borrador; pasa a Activo cuando se aprueba su vinculación
 * (fase 2) y a Rechazado si se rechaza. Activo e Inactivo se alternan con el botón de estado.
 */
enum CustomerStatus: string
{
    use HasLabelOptions;

    // Registrado, con el formato de vinculación en trámite.
    case Pending = 'pending';
    case Active = 'active';
    case Inactive = 'inactive';
    // Vinculación rechazada.
    case Rejected = 'rejected';

    /** Texto del estado en listados y detalle. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Active => 'Activo',
            self::Inactive => 'Inactivo',
            self::Rejected => 'Rechazado',
        };
    }

    /** Clases Bootstrap del badge según el estado. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-warning text-dark',
            self::Active => 'bg-success',
            self::Inactive => 'bg-secondary',
            self::Rejected => 'bg-danger',
        };
    }
}

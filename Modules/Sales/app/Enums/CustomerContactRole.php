<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Filas fijas de la sección 4 del formato ("Información relacionada con los pedidos / facturación electrónica"):
 * dos contactos de pedidos y el responsable de recibir la factura electrónica.
 */
enum CustomerContactRole: string
{
    use HasLabelOptions;

    case OrdersPrimary = 'orders_primary';
    case OrdersSecondary = 'orders_secondary';
    // Responsable de recibir la facturación electrónica.
    case Billing = 'billing';

    /** Texto de la fila tal como aparece en el formato. */
    public function label(): string
    {
        return match ($this) {
            self::OrdersPrimary => 'Pedidos',
            self::OrdersSecondary => 'Pedidos (segundo contacto)',
            self::Billing => 'Facturación electrónica',
        };
    }
}

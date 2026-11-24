<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

/**
 * Acciones registradas en el historial de una orden de compra.
 */
enum PurchaseOrderLogAction: string
{
    case Created = 'created';
    case Reviewed = 'reviewed';
    case Approved = 'approved';
    case Returned = 'returned';
    case Sent = 'sent';
    case Received = 'received';
    case ClosedWithShortages = 'closed_with_shortages';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Creada',
            self::Reviewed => 'Revisada',
            self::Approved => 'Aprobada',
            self::Returned => 'Devuelta a borrador',
            self::Sent => 'Enviada al proveedor',
            self::Received => 'Recepción registrada',
            self::ClosedWithShortages => 'Cerrada con faltantes',
            self::Voided => 'Anulada',
        };
    }
}

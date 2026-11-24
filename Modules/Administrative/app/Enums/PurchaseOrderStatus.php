<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de la orden de compra (paso 10): Borrador → Revisada → Aprobada → Enviada → Recibida parcial / Recibida.
 * Cerrada con faltantes: el proveedor no entregará lo que falta (vuelve a Por comprar). Anulada: con motivo, antes
 * de recibir nada.
 */
enum PurchaseOrderStatus: string
{
    use HasLabelOptions;

    case Draft = 'draft';
    case Reviewed = 'reviewed';
    case Approved = 'approved';
    case Sent = 'sent';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case ClosedWithShortages = 'closed_with_shortages';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Reviewed => 'Revisada',
            self::Approved => 'Aprobada',
            self::Sent => 'Enviada',
            self::PartiallyReceived => 'Recibida parcial',
            self::Received => 'Recibida',
            self::ClosedWithShortages => 'Cerrada con faltantes',
            self::Voided => 'Anulada',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary',
            self::Reviewed => 'bg-info text-dark',
            self::Approved => 'bg-primary',
            self::Sent => 'bg-dark',
            self::PartiallyReceived => 'bg-warning text-dark',
            self::Received => 'bg-success',
            self::ClosedWithShortages => 'bg-warning text-dark',
            self::Voided => 'bg-danger',
        };
    }

    /** Aprobada y aún esperando mercancía: se puede enviar, recibir o cerrar con faltantes. */
    public function awaitsGoods(): bool
    {
        return in_array($this, [self::Approved, self::Sent, self::PartiallyReceived], true);
    }

    /** @return list<self> Estados que cuentan para el acumulado del mes del proveedor (tope del FO-300-01). */
    public static function committed(): array
    {
        return [self::Reviewed, self::Approved, self::Sent, self::PartiallyReceived, self::Received, self::ClosedWithShortages];
    }
}

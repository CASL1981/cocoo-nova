<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de entrega de una línea de requisición en gestión (paso 9). Lo calcula RequisitionItem::syncDeliveryStatus()
 * a partir de lo aprobado, lo congelado (inventario / compra), lo entregado y lo marcado como no entregado.
 */
enum RequisitionItemDeliveryStatus: string
{
    use HasLabelOptions;

    // Hay unidades listas para entregar: del inventario o compradas que ya llegaron (deliverableQuantity() > 0).
    case Pending = 'pending';
    // Lo que falta se compra: se entrega cuando llegue la orden de compra o la compra por caja menor (paso 10).
    case ToPurchase = 'to_purchase';
    // No falta nada y se entregó algo.
    case Delivered = 'delivered';
    // No falta nada y no se entregó nada (todo quedó "No entregado" con su motivo).
    case NotDelivered = 'not_delivered';

    /** Texto en español del estado de la línea. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::ToPurchase => 'Por comprar',
            self::Delivered => 'Entregado',
            self::NotDelivered => 'No entregado',
        };
    }

    /** Clase Bootstrap de la etiqueta de color del estado de la línea. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-warning text-dark',
            self::ToPurchase => 'bg-info text-dark',
            self::Delivered => 'bg-success',
            self::NotDelivered => 'bg-danger',
        };
    }
}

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

    // Recién creada: se editan encabezado, líneas y precios.
    case Draft = 'draft';
    // Revisada por Administrativa; espera la aprobación del director.
    case Reviewed = 'reviewed';
    // Aprobada (valida el tope del FO-300-01 del proveedor y que toda línea tenga precio); ya se puede enviar o recibir.
    case Approved = 'approved';
    // Enviada por correo al proveedor.
    case Sent = 'sent';
    // Llegó una parte de la mercancía; aún hay líneas con cantidad pendiente.
    case PartiallyReceived = 'partially_received';
    // Todo lo pedido se recibió.
    case Received = 'received';
    // Cerrada sin recibir todo: lo pendiente se liberó y vuelve a "Por comprar" en las requisiciones.
    case ClosedWithShortages = 'closed_with_shortages';
    // Anulada con motivo: no cuenta para el tope del proveedor ni como pedido vigente.
    case Voided = 'voided';

    /** Texto en español del estado. */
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

    /** Clase Bootstrap de la etiqueta de color del estado. */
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

    /**
     * Estados que cuentan para el acumulado del mes del proveedor (tope del FO-300-01): toda orden desde
     * Revisada en adelante, excepto Borrador y Anulada.
     *
     * @return list<self>
     */
    public static function committed(): array
    {
        return [self::Reviewed, self::Approved, self::Sent, self::PartiallyReceived, self::Received, self::ClosedWithShortages];
    }
}

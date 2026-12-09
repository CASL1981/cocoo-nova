<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

/**
 * Acciones registradas en el historial de una orden de compra (PurchaseOrderLog::$action). Cada transición de
 * PurchaseOrderWorkflow / ReceivePurchases deja una fila con quién, cuándo y el comentario.
 */
enum PurchaseOrderLogAction: string
{
    // Orden generada desde el consolidado (GeneratePurchaseOrders) o creada como orden libre (ManagePurchaseOrderLines).
    case Created = 'created';
    // Revisada (paso previo a la aprobación; con firma electrónica si el parámetro está encendido).
    case Reviewed = 'reviewed';
    // Aprobada por el director de Administrativo o su reemplazo.
    case Approved = 'approved';
    // Devuelta a Borrador para corregir (anula las firmas electrónicas).
    case Returned = 'returned';
    // Enviada por correo al proveedor con el PDF.
    case Sent = 'sent';
    // Se registró una recepción (total o parcial) de mercancía.
    case Received = 'received';
    // Se liberó el faltante de una línea: lo no recibido ya no se espera del proveedor.
    case ShortageReleased = 'shortage_released';
    // Se cerró la orden con faltantes: lo no recibido vuelve a "Por comprar".
    case ClosedWithShortages = 'closed_with_shortages';
    // Anulada con motivo, antes de recibir mercancía.
    case Voided = 'voided';

    /** Texto en español de la acción para el historial de la orden. */
    public function label(): string
    {
        return match ($this) {
            self::Created => 'Creada',
            self::Reviewed => 'Revisada',
            self::Approved => 'Aprobada',
            self::Returned => 'Devuelta a borrador',
            self::Sent => 'Enviada al proveedor',
            self::Received => 'Recepción registrada',
            self::ShortageReleased => 'Faltante liberado',
            self::ClosedWithShortages => 'Cerrada con faltantes',
            self::Voided => 'Anulada',
        };
    }
}

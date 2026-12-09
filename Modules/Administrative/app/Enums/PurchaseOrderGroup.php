<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\ServicePointType;

/**
 * Grupo de C.U. de una orden de compra (decisión del 2026-11-20): por proveedor, categoría y período se hace una
 * orden para Oficina Principal y otra para las farmacias (y demás sedes), detallando cada C.U.
 */
enum PurchaseOrderGroup: string
{
    use HasLabelOptions;

    // Orden con las líneas de los C.U. de tipo Oficina Principal (ServicePointType::Headquarters).
    case Headquarters = 'headquarters';
    // Orden con las líneas de las farmacias y de cualquier otra sede que no sea Oficina Principal.
    case Pharmacies = 'pharmacies';

    /** Texto en español del grupo destinatario de la orden. */
    public function label(): string
    {
        return match ($this) {
            self::Headquarters => 'Oficina Principal',
            self::Pharmacies => 'Farmacias',
        };
    }

    /**
     * Grupo de una sede: Oficina Principal por su tipo; farmacias, sedes "Otro" y sede desconocida (null) van con
     * las farmacias. Lo usa GeneratePurchaseOrders para partir las órdenes por proveedor, categoría, período y grupo.
     */
    public static function forServicePointType(?ServicePointType $type): self
    {
        return $type === ServicePointType::Headquarters ? self::Headquarters : self::Pharmacies;
    }
}

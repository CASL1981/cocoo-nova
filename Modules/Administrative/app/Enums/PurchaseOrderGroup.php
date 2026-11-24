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

    case Headquarters = 'headquarters';
    case Pharmacies = 'pharmacies';

    public function label(): string
    {
        return match ($this) {
            self::Headquarters => 'Oficina Principal',
            self::Pharmacies => 'Farmacias',
        };
    }

    /** Grupo de una sede: Oficina Principal por su tipo; farmacias y sedes "Otro" van con las farmacias. */
    public static function forServicePointType(?ServicePointType $type): self
    {
        return $type === ServicePointType::Headquarters ? self::Headquarters : self::Pharmacies;
    }
}

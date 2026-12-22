<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/** "Cliente vinculado por" (espacio reservado de la empresa): la empresa directamente o un vendedor. */
enum CustomerLinkedBy: string
{
    use HasLabelOptions;

    case Company = 'company';
    case Seller = 'seller';

    /** Texto en el formulario y el detalle. */
    public function label(): string
    {
        return match ($this) {
            self::Company => 'La empresa',
            self::Seller => 'Vendedor',
        };
    }
}

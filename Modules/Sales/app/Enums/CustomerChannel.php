<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/** "Canal" del cliente (hoja Criterios del formato): Institucional o Comercial. */
enum CustomerChannel: string
{
    use HasLabelOptions;

    case Institutional = 'institutional';
    case Commercial = 'commercial';

    /** Texto como aparece en el formato. */
    public function label(): string
    {
        return match ($this) {
            self::Institutional => 'Institucional',
            self::Commercial => 'Comercial',
        };
    }
}

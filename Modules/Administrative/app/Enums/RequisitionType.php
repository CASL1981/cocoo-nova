<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de requisición: la ordinaria la crea el empleado (una por período y categoría); la extraordinaria la
 * habilita Administrativa para un empleado puntual, con justificación.
 */
enum RequisitionType: string
{
    use HasLabelOptions;

    case Ordinary = 'ordinary';
    case Extraordinary = 'extraordinary';

    public function label(): string
    {
        return match ($this) {
            self::Ordinary => 'Ordinaria',
            self::Extraordinary => 'Extraordinaria',
        };
    }
}

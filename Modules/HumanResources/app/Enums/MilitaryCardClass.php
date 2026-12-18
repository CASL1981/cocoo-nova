<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Clase de la libreta militar del empleado (Ley 1861 de 2017).
 */
enum MilitaryCardClass: string
{
    use HasLabelOptions;

    case First = 'first';
    case Second = 'second';

    public function label(): string
    {
        return match ($this) {
            self::First => 'Primera clase',
            self::Second => 'Segunda clase',
        };
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Sexo del empleado (hoja de vida). El valor es la letra que usaba el sistema anterior.
 */
enum Gender: string
{
    use HasLabelOptions;

    case Female = 'F';
    case Male = 'M';
    case Other = 'O';

    public function label(): string
    {
        return match ($this) {
            self::Female => 'Femenino',
            self::Male => 'Masculino',
            self::Other => 'Otro',
        };
    }
}

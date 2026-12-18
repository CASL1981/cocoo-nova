<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de evaluación de desempeño del empleado (RN-13).
 */
enum EvaluationType: string
{
    use HasLabelOptions;

    case Annual = 'annual';
    case Periodic = 'periodic';
    case Process = 'process';

    public function label(): string
    {
        return match ($this) {
            self::Annual => 'Anual',
            self::Periodic => 'Periódica',
            self::Process => 'De proceso',
        };
    }
}

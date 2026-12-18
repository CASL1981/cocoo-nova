<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Grupo sanguíneo y factor RH del empleado. El valor es el texto usual (A+, O-...).
 */
enum BloodType: string
{
    use HasLabelOptions;

    case APositive = 'A+';
    case ANegative = 'A-';
    case BPositive = 'B+';
    case BNegative = 'B-';
    case AbPositive = 'AB+';
    case AbNegative = 'AB-';
    case OPositive = 'O+';
    case ONegative = 'O-';

    public function label(): string
    {
        return $this->value;
    }
}

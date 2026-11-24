<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de PEP del formato de persona natural (FO-300-01 V10, casilla "TIPO DE PEP").
 */
enum PepType: string
{
    use HasLabelOptions;

    case National = 'national';
    case Foreign = 'foreign';
    case InternationalOrganization = 'international_organization';
    case PublicRecognition = 'public_recognition';

    public function label(): string
    {
        return match ($this) {
            self::National => 'PEP nacional',
            self::Foreign => 'PEP extranjera',
            self::InternationalOrganization => 'PEP de organización internacional',
            self::PublicRecognition => 'PEP por reconocimiento público / otra condición aplicable',
        };
    }
}

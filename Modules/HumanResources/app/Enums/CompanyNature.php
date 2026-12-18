<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Naturaleza de la empresa de una experiencia laboral de la hoja de vida.
 */
enum CompanyNature: string
{
    use HasLabelOptions;

    case Private = 'private';
    case Public = 'public';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Privada',
            self::Public => 'Pública',
            self::Mixed => 'Mixta',
        };
    }
}

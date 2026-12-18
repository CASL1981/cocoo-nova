<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Color con el que se muestra un nivel de evaluación (insignia del tema Bootstrap).
 */
enum EvaluationLevelColor: string
{
    use HasLabelOptions;

    case Danger = 'danger';
    case Warning = 'warning';
    case Success = 'success';
    case Info = 'info';
    case Primary = 'primary';
    case Secondary = 'secondary';

    public function label(): string
    {
        return match ($this) {
            self::Danger => 'Rojo',
            self::Warning => 'Amarillo',
            self::Success => 'Verde',
            self::Info => 'Azul',
            self::Primary => 'Morado',
            self::Secondary => 'Gris',
        };
    }

    public function badgeClass(): string
    {
        return $this === self::Warning ? 'bg-warning text-dark' : 'bg-'.$this->value;
    }
}

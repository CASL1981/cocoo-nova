<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado guardado de un período. Mientras está abierto, su etapa visible (Programado, Abierto, En
 * revisión, Revisión vencida) se deriva de las fechas: ver Period::phaseLabel().
 */
enum PeriodStatus: string
{
    use HasLabelOptions;

    case Open = 'open';
    case Management = 'management';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierto',
            self::Management => 'En gestión',
            self::Closed => 'Cerrado',
        };
    }
}

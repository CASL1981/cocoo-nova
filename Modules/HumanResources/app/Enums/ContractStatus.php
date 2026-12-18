<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado del contrato de trabajo: Activo o Terminado (con fecha y motivo de retiro). Los contratos no se eliminan:
 * se terminan, y un terminado se reabre si el empleado no tiene otro activo.
 */
enum ContractStatus: string
{
    use HasLabelOptions;

    case Active = 'active';
    case Terminated = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Terminated => 'Terminado',
        };
    }

    /** Distintivo: morado activo, gris terminado. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-primary',
            self::Terminated => 'bg-secondary',
        };
    }
}

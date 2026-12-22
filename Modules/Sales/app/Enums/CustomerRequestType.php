<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/** "Tipo de solicitud" del formato de clientes: primera vinculación o actualización de datos. */
enum CustomerRequestType: string
{
    use HasLabelOptions;

    case Linkage = 'linkage';
    case Update = 'update';

    /** Texto como aparece en el formato. */
    public function label(): string
    {
        return match ($this) {
            self::Linkage => 'Vinculación',
            self::Update => 'Actualización de datos',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de solicitud del formato FO-300-01: la primera versión es una vinculación; las siguientes, actualizaciones.
 */
enum ProviderRequestType: string
{
    use HasLabelOptions;

    // Primera versión del proveedor (casilla "Vinculación" del formato).
    case Linkage = 'linkage';
    // Versión creada por ProviderWorkflow::startUpdate (actualización anual, máximo una por año).
    case Update = 'update';

    /** Texto de la casilla "Tipo de solicitud" en el formulario y el PDF. */
    public function label(): string
    {
        return match ($this) {
            self::Linkage => 'Vinculación',
            self::Update => 'Actualización de datos',
        };
    }
}

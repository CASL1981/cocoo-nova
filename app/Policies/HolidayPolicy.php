<?php

declare(strict_types=1);

namespace App\Policies;

use App\Policies\Concerns\HasStandardModuleAbilities;

/**
 * Autorización de Configuración → Festivos. Generar los festivos de un año usa la habilidad create.
 */
final class HolidayPolicy
{
    use HasStandardModuleAbilities;

    protected string $module = 'holidays';
}

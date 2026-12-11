<?php

declare(strict_types=1);

namespace App\Policies;

use App\Policies\Concerns\HasStandardModuleAbilities;

/**
 * Autorización de los reemplazos de directores de proceso (los registra el Administrador).
 * Solo habilidades estándar con permisos process-substitutions-*: línea propia (y no la de processes)
 * porque un reemplazo decide quién aprueba requisiciones, proveedores y órdenes de compra.
 */
final class ProcessSubstitutionPolicy
{
    use HasStandardModuleAbilities;

    protected string $module = 'process-substitutions';
}

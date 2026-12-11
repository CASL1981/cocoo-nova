<?php

declare(strict_types=1);

namespace App\Policies;

use App\Policies\Concerns\HasStandardModuleAbilities;

/**
 * Autorización de Configuración → Festivos. Generar los festivos de un año usa la habilidad create.
 * Solo las habilidades estándar (permisos holidays-*), sin reglas extra: un festivo eliminado deja de
 * contar como día no hábil y "Generar festivos" no lo vuelve a crear. El interruptor del sábado hábil se
 * autoriza con holidays-update en la pantalla.
 */
final class HolidayPolicy
{
    use HasStandardModuleAbilities;

    protected string $module = 'holidays';
}

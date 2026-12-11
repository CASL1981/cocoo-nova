<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Support\PermissionCatalog;

/**
 * Consulta el permiso de Spatie "{módulo}-{acción}" del catálogo para el usuario (por sus roles o directo).
 * Base de HasStandardModuleAbilities y de las Policies escritas a mano (Users, Roles, Sedes, Características).
 */
trait ChecksModulePermissions
{
    // Cada Policy que use este trait debe declarar: protected string $module = 'xxx';

    /**
     * Ej.: con $module = 'holidays', can($actor, 'create') consulta "holidays-create". Si el permiso no está
     * sembrado, Spatie lanza PermissionDoesNotExist ("There is no permission named…").
     */
    protected function can(User $actor, string $action): bool
    {
        return $actor->hasPermissionTo(PermissionCatalog::permissionName($this->module, $action));
    }
}

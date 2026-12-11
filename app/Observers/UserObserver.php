<?php

namespace App\Observers;

use App\Models\Role;
use App\Models\User;

/**
 * Mantiene sincronizados los dos registros del rol (roles híbridos): users.role_id es el rol
 * primario que muestra la interfaz y model_has_roles de Spatie es el que da los permisos.
 * Registrado en AppServiceProvider::boot().
 */
class UserObserver
{
    /**
     * Tras crear o guardar: deja en Spatie exactamente el rol de role_id (syncRoles reemplaza
     * cualquier otro). Sin role_id, o si el rol ya no existe, el usuario queda sin roles de
     * Spatie y por tanto sin permisos.
     */
    public function saved(User $user): void
    {
        // Solo actuar si role_id cambió, o si es un registro recién creado con role_id ya asignado
        if (! $user->wasChanged('role_id') && ! ($user->wasRecentlyCreated && $user->role_id)) {
            return;
        }

        $role = $user->role_id ? Role::find($user->role_id) : null;

        $user->syncRoles($role ? [$role->name] : []);
    }
}

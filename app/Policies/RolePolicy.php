<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Policies\Concerns\ChecksModulePermissions;

/**
 * Autorización de Usuarios → Roles y permisos (permisos roles-*).
 * Reglas extra: no se elimina un rol asignado a usuarios; la matriz de permisos se edita con roles-update.
 * No define duplicate, toggle, restore ni import: el Gate los niega.
 */
class RolePolicy
{
    use ChecksModulePermissions;

    protected string $module = 'roles';

    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    public function create(User $actor): bool
    {
        return $this->can($actor, 'create');
    }

    public function update(User $actor, Role $role): bool
    {
        return $this->can($actor, 'update');
    }

    public function view(User $actor, Role $role): bool
    {
        return $this->can($actor, 'read');   // mismo permiso 'roles-read' que ya usa viewAny()
    }

    /**
     * Eliminar: roles-delete y ningún usuario, incluidos los eliminados, con este rol como primario
     * (users.role_id; UserObserver lo mantiene igual al rol de Spatie). Ver Role::hasUsers().
     */
    public function delete(User $actor, Role $role): bool
    {
        return $this->can($actor, 'delete') && ! $role->hasUsers();
    }

    public function managePermissions(User $actor, Role $role): bool
    {
        // Se reutiliza 'update' porque asignar permisos es parte de administrar el rol.
        // Si más adelante se separa (ej. editar el nombre pero no tocar permisos),
        // pasaría a una habilidad propia.
        return $this->can($actor, 'update');
    }
}

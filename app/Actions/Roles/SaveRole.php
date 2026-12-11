<?php

namespace App\Actions\Roles;

use App\Models\Role;

/**
 * Punto único de escritura de roles (nombre y guard). Los permisos del rol se asignan
 * aparte, desde la matriz de permisos (RolePermissionsModal).
 */
class SaveRole
{
    /**
     * Sin dependencias.
     */
    public function __construct()
    {
        //
    }

    /**
     * Crea (sin $role) o actualiza un rol con datos ya validados.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Role $role = null): Role
    {
        $role ??= new Role;
        $role->fill($data)->save();

        return $role;
    }
}

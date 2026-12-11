<?php

namespace App\Policies;

use App\Models\Characteristic;
use App\Models\User;
use App\Policies\Concerns\ChecksModulePermissions;

/**
 * Autorización de Utilidades → Características (listas de opciones de los formularios).
 * Permisos "characteristics-*"; regla extra: no se elimina una característica con opciones (incluso inactivas).
 * Activar/inactivar con characteristics-toggle. No define import: el Gate lo niega.
 */
class CharacteristicPolicy
{
    use ChecksModulePermissions;

    protected string $module = 'characteristics';

    /** Ver el listado: characteristics-read. */
    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    public function view(User $actor, Characteristic $c): bool
    {
        return $this->can($actor, 'read');
    }

    public function create(User $actor): bool
    {
        return $this->can($actor, 'create');
    }

    /** Duplicar un registro exige el mismo permiso de crear. */
    public function duplicate(User $actor, Characteristic $c): bool
    {
        return $this->can($actor, 'create');
    }

    public function update(User $actor, Characteristic $c): bool
    {
        return $this->can($actor, 'update');
    }

    /**
     * Eliminar: characteristics-delete y sin opciones no eliminadas (las opciones eliminadas lógicamente no
     * bloquean). Primero se eliminan las opciones.
     */
    public function delete(User $actor, Characteristic $c): bool
    {
        return $this->can($actor, 'delete') && $c->options()->doesntExist();
    }

    /** Activar/inactivar: characteristics-toggle (sin él, el botón no aparece y el Gate lo niega). */
    public function toggle(User $actor, Characteristic $c): bool
    {
        return $this->can($actor, 'toggle');
    }

    /**
     * Restaurar una característica eliminada requiere el permiso de reversar.
     */
    public function restore(User $actor, Characteristic $c): bool
    {
        return $this->can($actor, 'reverse');
    }
}

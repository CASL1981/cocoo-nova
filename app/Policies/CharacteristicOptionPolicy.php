<?php

namespace App\Policies;

use App\Models\CharacteristicOption;
use App\Models\User;
use App\Policies\Concerns\ChecksModulePermissions;

/**
 * Autorización de las opciones de una característica (panel detalle de Utilidades → Características).
 *
 * Usa la misma línea de permisos "characteristics-*" que la característica. Regla extra: duplicar, editar,
 * eliminar y restaurar exigen que la característica padre no esté eliminada (crear lo valida el formulario
 * con Rule::exists sin eliminados). Activar/inactivar con characteristics-toggle. No define import: el Gate lo niega.
 */
class CharacteristicOptionPolicy
{
    use ChecksModulePermissions;

    protected string $module = 'characteristics';   // mismo módulo que Characteristic, a propósito

    /** Ver las opciones: characteristics-read. */
    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    public function view(User $actor, CharacteristicOption $o): bool
    {
        return $this->can($actor, 'read');
    }

    public function create(User $actor): bool
    {
        return $this->can($actor, 'create');
    }

    /** Duplicar exige el permiso de crear y que la característica de la opción no esté eliminada. */
    public function duplicate(User $actor, CharacteristicOption $o): bool
    {
        return $this->can($actor, 'create') && $this->parentIsActive($o);
    }

    public function update(User $actor, CharacteristicOption $o): bool
    {
        return $this->can($actor, 'update') && $this->parentIsActive($o);
    }

    public function delete(User $actor, CharacteristicOption $o): bool
    {
        return $this->can($actor, 'delete') && $this->parentIsActive($o);
    }

    /** Activar/inactivar: characteristics-toggle y la característica de la opción no eliminada. */
    public function toggle(User $actor, CharacteristicOption $o): bool
    {
        return $this->can($actor, 'toggle') && $this->parentIsActive($o);
    }

    public function restore(User $actor, CharacteristicOption $o): bool
    {
        return $this->can($actor, 'reverse') && $this->parentIsActive($o);
    }

    /**
     * Una opción solo se modifica si su característica no está eliminada.
     * La relación excluye las características eliminadas (SoftDeletes),
     * por lo que no existe cuando la característica padre está eliminada.
     */
    private function parentIsActive(CharacteristicOption $o): bool
    {
        return $o->characteristic()->exists();
    }
}

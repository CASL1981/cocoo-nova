<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Habilidades estándar de un CRUD mapeadas a las acciones de PermissionCatalog.
 *
 * La Policy consumidora declara $module y sobrescribe solo las habilidades
 * que tengan reglas de negocio adicionales (p. ej. no eliminar con dependencias).
 *
 * Mapa habilidad → acción: viewAny y view → read; create y duplicate → create; update → update;
 * delete → delete; toggle → toggle; restore → reverse; import → import. La acción process no tiene
 * habilidad estándar: cada Policy define la suya si el módulo la usa.
 * Para extender una habilidad se renombra la del trait (ej. `delete as private deletePermission`) y se
 * llama dentro de la nueva junto con la regla extra.
 */
trait HasStandardModuleAbilities
{
    use ChecksModulePermissions;

    /** Ver el listado del módulo: permiso {módulo}-read. */
    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    /** Ver un registro (detalle, auditoría): permiso {módulo}-read, igual que el listado. */
    public function view(User $actor, Model $model): bool
    {
        return $this->can($actor, 'read');
    }

    /** Crear: permiso {módulo}-create. */
    public function create(User $actor): bool
    {
        return $this->can($actor, 'create');
    }

    /** Duplicar un registro exige el mismo permiso de crear. */
    public function duplicate(User $actor, Model $model): bool
    {
        return $this->can($actor, 'create');
    }

    /** Editar: permiso {módulo}-update. */
    public function update(User $actor, Model $model): bool
    {
        return $this->can($actor, 'update');
    }

    /** Eliminar (lógico, SoftDeletes): permiso {módulo}-delete. */
    public function delete(User $actor, Model $model): bool
    {
        return $this->can($actor, 'delete');
    }

    /** Activar o inactivar (toggle masivo de HasBulkRowActions): permiso {módulo}-toggle. */
    public function toggle(User $actor, Model $model): bool
    {
        return $this->can($actor, 'toggle');
    }

    /** Restaurar un eliminado: permiso {módulo}-reverse (deshacer). */
    public function restore(User $actor, Model $model): bool
    {
        return $this->can($actor, 'reverse');
    }

    /** Importación masiva desde Excel/CSV (crea y actualiza registros). */
    public function import(User $actor): bool
    {
        return $this->can($actor, 'import');
    }
}

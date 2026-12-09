<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\Reevaluation;

/**
 * Reevaluaciones de proveedores (línea provider-reevaluations): read consulta, create crea, update califica y edita el
 * Borrador, delete elimina un Borrador, process finaliza y reverse reabre una finalizada (o restaura una eliminada).
 * Decisión del 2026-12-04: la hace y la cierra quien tenga el permiso, sin aprobación ni firma.
 */
final class ReevaluationPolicy
{
    use HasStandardModuleAbilities {
        update as private standardUpdate;
        delete as private standardDelete;
    }

    /** Slug de la línea de permisos: las habilidades estándar exigen `provider-reevaluations-{acción}`. */
    protected string $module = 'provider-reevaluations';

    /** Calificar y editar el encabezado: permiso `provider-reevaluations-update`, en Borrador y no eliminada. */
    public function update(User $actor, Model $model): bool
    {
        return $this->standardUpdate($actor, $model) && $model instanceof Reevaluation && $model->isDraft() && ! $model->trashed();
    }

    /** Eliminar: permiso `provider-reevaluations-delete` y solo en Borrador (una finalizada se conserva). */
    public function delete(User $actor, Model $model): bool
    {
        return $this->standardDelete($actor, $model) && $model instanceof Reevaluation && $model->isDraft();
    }

    /** Finalizar (cerrar con su calificación): permiso `provider-reevaluations-process`, en Borrador y no eliminada. */
    public function finalize(User $actor, Reevaluation $reevaluation): bool
    {
        return $this->can($actor, 'process') && $reevaluation->isDraft() && ! $reevaluation->trashed();
    }

    /** Reabrir una finalizada (vuelve a Borrador): permiso `provider-reevaluations-reverse` y no eliminada. */
    public function reopen(User $actor, Reevaluation $reevaluation): bool
    {
        return $this->can($actor, 'reverse') && ! $reevaluation->isDraft() && ! $reevaluation->trashed();
    }
}

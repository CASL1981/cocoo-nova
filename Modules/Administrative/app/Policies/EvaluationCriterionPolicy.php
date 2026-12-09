<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Autorización de Administrativo → Evaluación de proveedores → Criterios de evaluación (línea
 * provider-evaluation-criteria). Un criterio asignado a un proveedor no se elimina: se inactiva.
 */
final class EvaluationCriterionPolicy
{
    use HasStandardModuleAbilities {
        delete as private standardDelete;
    }

    /** Slug de la línea de permisos: las habilidades estándar exigen `provider-evaluation-criteria-{acción}`. */
    protected string $module = 'provider-evaluation-criteria';

    /**
     * Eliminar un criterio: exige el permiso `provider-evaluation-criteria-delete` y que el criterio
     * no esté asignado a ninguna vinculación de proveedor (EvaluationCriterion::isInUse()); si lo
     * está, solo se puede inactivar.
     */
    public function delete(User $actor, Model $model): bool
    {
        return $this->standardDelete($actor, $model)
            && $model instanceof EvaluationCriterion && ! $model->isInUse();
    }
}

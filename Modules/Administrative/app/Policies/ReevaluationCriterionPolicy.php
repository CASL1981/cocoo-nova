<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * Criterios de reevaluación (FO-400-38): misma línea de permisos que los criterios de evaluación del FO-400-37
 * (provider-evaluation-criteria), porque los dos son la configuración de la evaluación de proveedores. Un criterio
 * usado en alguna reevaluación no se elimina: se inactiva.
 */
final class ReevaluationCriterionPolicy
{
    use HasStandardModuleAbilities {
        delete as private standardDelete;
    }

    /** Slug de la línea de permisos: las habilidades estándar exigen `provider-evaluation-criteria-{acción}`. */
    protected string $module = 'provider-evaluation-criteria';

    /**
     * Eliminar un criterio de reevaluación: permiso `provider-evaluation-criteria-delete` y que no haya
     * sido copiado a ninguna reevaluación (sin ReevaluationItem asociados).
     */
    public function delete(User $actor, Model $model): bool
    {
        return $this->standardDelete($actor, $model)
            && $model instanceof ReevaluationCriterion && ! $model->items()->exists();
    }
}

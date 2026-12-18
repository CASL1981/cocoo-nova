<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

use App\Enums\Status;
use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Autorización de Talento Humano → Niveles de evaluación (línea evaluation-levels). Además del permiso, no se
 * activa ni se restaura un nivel activo cuyo rango se cruce con otro nivel activo. Eliminar se permite siempre:
 * las evaluaciones guardan su propia interpretación.
 */
final class EvaluationLevelPolicy
{
    use HasStandardModuleAbilities {
        toggle as private togglePermission;
        restore as private restorePermission;
    }

    protected string $module = 'evaluation-levels';

    public function toggle(User $actor, Model $model): bool
    {
        return $this->togglePermission($actor, $model) && $model instanceof EvaluationLevel
            && ($model->status === Status::Active || ! $model->overlaps());
    }

    public function restore(User $actor, Model $model): bool
    {
        return $this->restorePermission($actor, $model) && $model instanceof EvaluationLevel
            && ($model->status !== Status::Active || ! $model->overlaps());
    }
}

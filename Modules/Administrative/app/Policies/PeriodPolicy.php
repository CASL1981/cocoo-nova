<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\Period;

/**
 * Autorización de Administrativo → Períodos (línea supply-periods). Un período con requisiciones no se
 * elimina ni cambia de fechas de inicio o duración (lo valida también la pantalla).
 */
final class PeriodPolicy
{
    use HasStandardModuleAbilities {
        delete as private deletePermission;
        restore as private restorePermission;
    }

    protected string $module = 'supply-periods';

    /**
     * Restaurar un período eliminado solo si no se cruza con uno vigente (ej. un mensual borrado al pasar a
     * trimestral no vuelve encima del trimestre).
     *
     * @param  Period  $model
     */
    public function restore(User $actor, Model $model): bool
    {
        return $this->restorePermission($actor, $model)
            && Period::query()->whereKeyNot($model->getKey())
                ->whereDate('starts_on', '<=', $model->ends_on->toDateString())
                ->whereDate('ends_on', '>=', $model->starts_on->toDateString())
                ->doesntExist();
    }

    /** @param Period $model */
    public function delete(User $actor, Model $model): bool
    {
        return $this->deletePermission($actor, $model) && $model->requisitions()->withTrashed()->doesntExist();
    }
}

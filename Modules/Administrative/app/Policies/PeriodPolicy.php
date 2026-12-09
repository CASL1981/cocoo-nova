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

    /** Slug de la línea de permisos: las habilidades estándar exigen `supply-periods-{acción}`. */
    protected string $module = 'supply-periods';

    /**
     * Restaurar un período eliminado: permiso `supply-periods-reverse` y que no se cruce con un período
     * no eliminado (ej. un mensual borrado al pasar a trimestral no vuelve encima del trimestre).
     *
     * Hay cruce cuando otro período empieza antes o el mismo día en que este termina y termina después
     * o el mismo día en que este empieza (otro.inicio ≤ este.fin y otro.fin ≥ este.inicio).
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

    /**
     * Cerrar un período (botón de Administrativa): permiso `supply-periods-process`, período no eliminado y no
     * cerrado. Las demás condiciones (corte vencido, nada por revisar ni entregar) las valida ClosePeriod::close().
     */
    public function close(User $actor, Period $period): bool
    {
        return $actor->can('supply-periods-process') && ! $period->trashed() && ! $period->isClosed();
    }

    /** Reabrir un período cerrado: permiso `supply-periods-reverse` y período no eliminado. */
    public function reopen(User $actor, Period $period): bool
    {
        return $actor->can('supply-periods-reverse') && ! $period->trashed() && $period->isClosed();
    }

    /**
     * Eliminar un período: permiso `supply-periods-delete` y que no tenga requisiciones, contando también
     * las eliminadas (conservan la referencia al período).
     *
     * @param  Period  $model
     */
    public function delete(User $actor, Model $model): bool
    {
        return $this->deletePermission($actor, $model) && $model->requisitions()->withTrashed()->doesntExist();
    }
}

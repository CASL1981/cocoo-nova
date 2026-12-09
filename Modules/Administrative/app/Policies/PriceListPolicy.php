<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Enums\Status;
use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\PriceList;

/**
 * Autorización de Administrativo → Listas de precios (línea price-lists).
 *
 * Además del permiso: no se activa ni se restaura una lista activa si su vigencia se cruza con otra
 * lista activa del mismo proveedor.
 */
final class PriceListPolicy
{
    use HasStandardModuleAbilities {
        toggle as private togglePermission;
        restore as private restorePermission;
    }

    /** Slug de la línea de permisos: las habilidades estándar exigen `price-lists-{acción}`. */
    protected string $module = 'price-lists';

    /**
     * Activar o inactivar una lista: permiso `price-lists-toggle`.
     *
     * @param  PriceList  $model
     */
    public function toggle(User $actor, Model $model): bool
    {
        // Inactivar siempre se permite; activar, solo sin cruce de vigencias.
        return $this->togglePermission($actor, $model) && ($model->status === Status::Active || ! $model->overlaps());
    }

    /**
     * Restaurar una lista eliminada: permiso `price-lists-reverse`. Si la lista está activa, además no
     * debe cruzar vigencias con otra lista activa del mismo proveedor; una inactiva se restaura siempre.
     *
     * @param  PriceList  $model
     */
    public function restore(User $actor, Model $model): bool
    {
        return $this->restorePermission($actor, $model) && ($model->status !== Status::Active || ! $model->overlaps());
    }
}

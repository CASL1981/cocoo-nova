<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Autorización de los precios de una lista (línea price-lists). Los precios de una lista inactiva o
 * eliminada no se editan, eliminan ni restauran (PriceList::pricesEditable()); un ítem no se restaura
 * si su artículo ya está otra vez en la lista.
 */
final class PriceListItemPolicy
{
    use HasStandardModuleAbilities {
        update as private updatePermission;
        delete as private deletePermission;
        restore as private restorePermission;
    }

    /** Slug de la línea de permisos: las habilidades estándar exigen `price-lists-{acción}`. */
    protected string $module = 'price-lists';

    /**
     * Editar un precio: permiso `price-lists-update` y lista activa y no eliminada.
     *
     * @param  PriceListItem  $model
     */
    public function update(User $actor, Model $model): bool
    {
        return $this->updatePermission($actor, $model) && $this->listIsActive($model);
    }

    /**
     * Eliminar un precio: permiso `price-lists-delete` y lista activa y no eliminada.
     *
     * @param  PriceListItem  $model
     */
    public function delete(User $actor, Model $model): bool
    {
        return $this->deletePermission($actor, $model) && $this->listIsActive($model);
    }

    /**
     * Restaurar un precio eliminado: permiso `price-lists-reverse`, lista activa y no eliminada, y que el
     * mismo artículo no tenga ya otro precio vigente (no eliminado) en la lista, porque un artículo
     * aparece una sola vez por lista.
     *
     * @param  PriceListItem  $model
     */
    public function restore(User $actor, Model $model): bool
    {
        return $this->restorePermission($actor, $model) && $this->listIsActive($model)
            && PriceListItem::query()->where('price_list_id', $model->price_list_id)->where('article_id', $model->article_id)->doesntExist();
    }

    /** La lista del precio admite cambios (activa y no eliminada); sin lista cargada se niega. */
    private function listIsActive(PriceListItem $item): bool
    {
        return (bool) $item->priceList?->pricesEditable();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Support\VatRates;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Punto único de escritura de los precios de una lista (pantalla, importación y carga inicial).
 *
 * Reglas: la lista debe estar activa y no eliminada (una lista inactiva o eliminada no cambia sus
 * precios); un artículo aparece una sola vez por lista (sin contar los ítems eliminados). El valor
 * unitario es antes de IVA.
 */
final class SavePriceListItem
{
    /**
     * Crea o actualiza el precio de un artículo en la lista.
     *
     * @param  PriceList  $list  lista a la que pertenece el precio
     * @param  array<string, mixed>  $data  article_id, unit_price, vat_rate
     * @param  ?PriceListItem  $item  precio a editar; null = agregar uno nuevo
     * @return PriceListItem el precio guardado
     *
     * @throws ValidationException|QueryException ValidationException si la lista no admite
     *                                            cambios (inactiva o eliminada), la tarifa de IVA no es válida o el artículo ya está
     *                                            en la lista; QueryException ante un error de la base de datos
     */
    public function execute(PriceList $list, array $data, ?PriceListItem $item = null): PriceListItem
    {
        if (! $list->pricesEditable()) {
            throw ValidationException::withMessages(['article_id' => PriceList::LOCKED_MESSAGE]);
        }

        $item ??= new PriceListItem;

        // La tarifa debe ser una de las vigentes en Características (o la que ya tenía el precio).
        if (array_key_exists('vat_rate', $data) && ! VatRates::isValid($data['vat_rate'], $item->exists ? $item->vat_rate : null)) {
            throw ValidationException::withMessages(['vat_rate' => 'La tarifa de IVA no está entre las vigentes (Utilidades → Características → Tarifas de IVA).']);
        }

        $item->fill($data);
        $item->price_list_id = $list->id;

        // El modelo usa SoftDeletes: un artículo cuyo precio se eliminó puede volver a agregarse a la lista.
        $repeated = PriceListItem::query()->where('price_list_id', $list->id)->where('article_id', $item->article_id)
            ->when($item->exists, fn ($query) => $query->whereKeyNot($item->id))->exists();

        if ($repeated) {
            throw ValidationException::withMessages(['article_id' => 'El artículo ya está en esta lista: edita su precio.']);
        }

        $item->save();

        return $item;
    }
}

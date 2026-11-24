<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\PriceList;

/**
 * Punto único de escritura del encabezado de las listas de precios (pantalla y carga inicial).
 *
 * Regla: una lista activa no puede cruzar su vigencia con otra lista activa del mismo proveedor.
 */
final class SavePriceList
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?PriceList $list = null): PriceList
    {
        $list ??= new PriceList(['status' => Status::Active]);
        $list->fill($data);

        if ($list->status === Status::Active && $list->overlaps()) {
            $other = PriceList::overlapping($list->provider_id, $list->valid_from, $list->valid_to, $list->id);

            throw ValidationException::withMessages(['valid_from' => "La vigencia se cruza con la lista activa \"{$other?->name}\" ({$other?->validityLabel()}) del mismo proveedor."]);
        }

        $list->save();

        return $list;
    }
}

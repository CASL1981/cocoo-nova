<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use Illuminate\Database\QueryException;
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
     * Crea o actualiza el encabezado de una lista. Una lista nueva nace Activa salvo que los datos digan otro estado;
     * `valid_to` nulo = vigencia sin fin.
     *
     * @param  array<string, mixed>  $data  provider_id, name, valid_from, valid_to y, opcional, status
     * @param  ?PriceList  $list  lista a editar; null = crear una nueva
     * @return PriceList la lista guardada
     *
     * @throws ValidationException|QueryException ValidationException si queda activa y su vigencia se cruza con otra lista activa del mismo proveedor
     */
    public function execute(array $data, ?PriceList $list = null): PriceList
    {
        $list ??= new PriceList(['status' => Status::Active]);
        $list->fill($data);

        // Solo las listas activas compiten entre sí: una inactiva puede cruzar fechas (ej. la copia que se prepara).
        if ($list->status === Status::Active && $list->overlaps()) {
            // Se busca la lista con la que choca solo para nombrarla en el mensaje.
            $other = PriceList::overlapping($list->provider_id, $list->valid_from, $list->valid_to, $list->id);

            throw ValidationException::withMessages(['valid_from' => "La vigencia se cruza con la lista activa \"{$other?->name}\" ({$other?->validityLabel()}) del mismo proveedor."]);
        }

        $list->save();

        return $list;
    }
}

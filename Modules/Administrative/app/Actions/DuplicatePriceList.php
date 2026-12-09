<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Duplica una lista de precios CON sus ítems (ej. la de 2026 como base de la de 2027). A diferencia
 * del duplicado genérico, aquí el detalle sí se copia: es lo que el usuario necesita para actualizar
 * precios. La copia nace Inactiva (no compite con la vigente) y con " (COPIA)" en el nombre; los
 * ítems eliminados no se copian.
 */
final class DuplicatePriceList
{
    /**
     * Crea la copia de la lista y de sus ítems vigentes en una sola transacción (todo o nada).
     *
     * @param  PriceList  $source  lista de origen
     * @return PriceList la copia, Inactiva, con el mismo proveedor y vigencia que el origen
     */
    public function execute(PriceList $source): PriceList
    {
        return DB::transaction(function () use ($source): PriceList {
            // replicate() copia todos los atributos salvo los de auditoría y borrado: la copia es un registro nuevo
            // (su auditoría la llena Userstamps al guardar) y nunca nace eliminada.
            $copy = $source->replicate(['created_by', 'updated_by', 'deleted_by', 'deleted_at']);
            // Se recortan los primeros 92 caracteres del nombre para que, con " (COPIA)" (8 caracteres), no pase de
            // 100, el largo de la columna.
            $copy->name = mb_substr($source->name, 0, 92).' (COPIA)';
            $copy->status = Status::Inactive;
            $copy->save();

            // items() excluye los ítems eliminados (SoftDeletes); de cada uno se copian artículo, precio antes de IVA y tarifa.
            $source->items()->get()->each(function (PriceListItem $item) use ($copy): void {
                $copy->items()->create($item->only(['article_id', 'unit_price', 'vat_rate']));
            });

            return $copy;
        });
    }
}

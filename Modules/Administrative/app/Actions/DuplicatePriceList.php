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
    public function execute(PriceList $source): PriceList
    {
        return DB::transaction(function () use ($source): PriceList {
            $copy = $source->replicate(['created_by', 'updated_by', 'deleted_by', 'deleted_at']);
            $copy->name = mb_substr($source->name, 0, 92).' (COPIA)';
            $copy->status = Status::Inactive;
            $copy->save();

            $source->items()->get()->each(function (PriceListItem $item) use ($copy): void {
                $copy->items()->create($item->only(['article_id', 'unit_price', 'vat_rate']));
            });

            return $copy;
        });
    }
}

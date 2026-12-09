<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\Database\Factories\PriceListItemFactory;

/**
 * Precio de un artículo en una lista (valor unitario antes de IVA y tarifa de IVA). La marca es la
 * del artículo; las tarifas de IVA vigentes vienen de la característica "Tarifas de IVA" (App\Support\VatRates)
 * y cada precio guarda el porcentaje aplicado.
 *
 * Un artículo aparece una sola vez por lista entre los ítems no eliminados (SavePriceListItem y la
 * Policy al restaurar).
 *
 * Tabla administrative_price_list_items. Escritura con SavePriceListItem (solo en listas con pricesEditable()).
 *
 * @property int $id
 * @property int $price_list_id
 * @property int $article_id
 * @property string $unit_price Valor unitario ANTES de IVA, en pesos con 2 decimales (cast decimal:2 → texto).
 * @property string $vat_rate Tarifa de IVA en porcentaje, ej. "19.00" (no fracción: 19 = 19 %).
 * @property-read PriceList|null $priceList
 * @property-read Article|null $article
 */
final class PriceListItem extends Model
{
    /** @use HasFactory<PriceListItemFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'administrative_price_list_items';

    protected $fillable = ['price_list_id', 'article_id', 'unit_price', 'vat_rate'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'vat_rate' => 'decimal:2',
        ];
    }

    protected static function newFactory(): PriceListItemFactory
    {
        return PriceListItemFactory::new();
    }

    /**
     * Lista a la que pertenece el precio (incluye eliminadas).
     *
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class)->withTrashed();
    }

    /**
     * Artículo del precio (incluye eliminados).
     *
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
    }

    /**
     * Valor unitario con IVA (solo informativo): precio × (1 + tarifa / 100), redondeado a 2 decimales.
     * Ej.: 10.000 con IVA 19 → 10.000 × 1,19 = 11.900.
     */
    public function priceWithVat(): float
    {
        return round((float) $this->unit_price * (1 + (float) $this->vat_rate / 100), 2);
    }

    /**
     * Precio vigente de cada artículo en la fecha: el de la lista activa de su proveedor cuya vigencia
     * la cubre. Los artículos sin precio no aparecen ("Sin precio").
     *
     * Agrupa los artículos por proveedor preferido y hace una consulta de lista + una de precios por proveedor
     * (no por artículo). Si el artículo no está en la lista vigente de su proveedor, no tiene precio aunque
     * esté en la lista de otro proveedor.
     *
     * @param  iterable<Article>  $articles
     * @return Collection<int, self> artículo => ítem
     */
    public static function currentFor(iterable $articles, CarbonInterface|string $date): Collection
    {
        $byProvider = collect($articles)->groupBy('preferred_provider_id');
        $prices = collect();

        foreach ($byProvider as $providerId => $group) {
            $list = PriceList::query()->where('provider_id', $providerId)->validOn($date)->first();

            if ($list === null) {
                continue;
            }

            $list->items()->whereIn('article_id', $group->pluck('id'))->get()
                ->each(fn (self $item) => $prices->put($item->article_id, $item));
        }

        return $prices;
    }
}

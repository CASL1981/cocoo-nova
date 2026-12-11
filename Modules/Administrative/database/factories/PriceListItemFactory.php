<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Fábrica de precios de una lista (tabla `administrative_price_list_items`).
 *
 * @extends Factory<PriceListItem>
 */
final class PriceListItemFactory extends Factory
{
    protected $model = PriceListItem::class;

    /**
     * Estado por defecto: precio de un artículo nuevo en una lista nueva.
     * Ojo: la lista y el artículo se crean con proveedores distintos; PriceListItem::currentFor()
     * busca la lista del proveedor preferido del artículo, así que para que el precio cuente como
     * "vigente" la prueba debe usar el mismo proveedor en ambos.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'article_id' => Article::factory(),
            // Precio unitario ANTES de IVA, en pesos enteros entre $500 y $50.000.
            'unit_price' => fake()->numberBetween(500, 50000),
            // Tarifa de IVA en porcentaje (19 %), una de las opciones sembradas de `vat_rates` (0/5/19).
            // Ej. precio 10.000 → con IVA 11.900.
            'vat_rate' => 19,
        ];
    }
}

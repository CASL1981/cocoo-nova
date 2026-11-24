<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * @extends Factory<PriceListItem>
 */
final class PriceListItemFactory extends Factory
{
    protected $model = PriceListItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'article_id' => Article::factory(),
            'unit_price' => fake()->numberBetween(500, 50000),
            'vat_rate' => 19,
        ];
    }
}

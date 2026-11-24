<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;

/**
 * @extends Factory<RequisitionItem>
 */
final class RequisitionItemFactory extends Factory
{
    protected $model = RequisitionItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'requisition_id' => Requisition::factory(),
            'article_id' => Article::factory(),
            'requested_quantity' => fake()->numberBetween(1, 10),
        ];
    }
}

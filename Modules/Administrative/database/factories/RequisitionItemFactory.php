<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionItem;

/**
 * Fábrica de líneas de requisición (tabla `administrative_requisition_items`; sin SoftDeletes ni Userstamps).
 *
 * @extends Factory<RequisitionItem>
 */
final class RequisitionItemFactory extends Factory
{
    protected $model = RequisitionItem::class;

    /**
     * Estado por defecto: entre 1 y 10 unidades pedidas de un artículo nuevo, sin cantidad aprobada
     * ni gestión. No valida el tope mensual (`max_request_quantity` × meses) ni que la categoría del
     * artículo coincida con la de la requisición; eso lo hace ManageRequisitionLines.
     *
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

<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;

/**
 * Solo para pruebas de lectura: los movimientos reales se registran con RegisterKardexMovement,
 * que calcula el saldo y actualiza el artículo.
 *
 * @extends Factory<KardexMovement>
 */
final class KardexMovementFactory extends Factory
{
    protected $model = KardexMovement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'article_id' => Article::factory()->state(['is_stocked' => true]),
            'moved_on' => now()->toDateString(),
            'type' => KardexMovementType::Entry,
            'quantity' => 10,
            'balance' => 10,
        ];
    }
}

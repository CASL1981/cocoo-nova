<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;

/**
 * Solo para pruebas de lectura: los movimientos reales se registran con RegisterKardexMovement,
 * que calcula el saldo y actualiza el artículo. Tabla `administrative_kardex_movements`.
 *
 * @extends Factory<KardexMovement>
 */
final class KardexMovementFactory extends Factory
{
    protected $model = KardexMovement::class;

    /**
     * Estado por defecto: Entrada de 10 unidades hoy en un artículo nuevo con kardex, con saldo 10
     * (saldo anterior 0 + 10). No actualiza `administrative_articles.stock_quantity`, que queda en su
     * valor por defecto (0): si la prueba lee el saldo del artículo, debe usar RegisterKardexMovement.
     *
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

<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Database\Factories;

use App\Enums\Status;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pharmacy\App\Models\StockOut;

/**
 * Fábrica de agotados (tabla `pharmacy_stock_outs`).
 */
class StockOutFactory extends Factory
{
    /**
     * Modelo de la fábrica.
     */
    protected $model = StockOut::class;

    /**
     * Estado por defecto: agotado Activo con circular de hasta un año atrás y genérico único.
     * El genérico único respeta la regla de un solo agotado activo por código genérico
     * (StockOut::activeExistsFor()), que la fábrica no valida.
     */
    public function definition(): array
    {
        return [
            'generic_name' => fake()->words(2, true),
            'product_name' => fake()->words(3, true),
            'brand' => fake()->company(),
            'classification' => fake()->words(2, true),
            'circular_number' => (string) fake()->numberBetween(1000, 999999),
            // Fecha de la circular entre hace un año y hoy.
            'circular_date' => fake()->dateTimeBetween('-1 year'),
            // Rango amplio (100.000–99.999.999) para no agotar unique() en la suite
            // (sección Testing de CLAUDE.md: factories con rangos amplios).
            'generic_code' => (string) fake()->unique()->numberBetween(100000, 99999999),
            'status' => Status::Active,
        ];
    }
}

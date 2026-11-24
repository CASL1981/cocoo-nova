<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\EconomicActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EconomicActivity>
 */
final class EconomicActivityFactory extends Factory
{
    protected $model = EconomicActivity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => (string) fake()->unique()->numberBetween(1000, 9999),
            'description' => 'Actividad de prueba '.fake()->unique()->numerify('#####'),
            'status' => 'active',
        ];
    }
}

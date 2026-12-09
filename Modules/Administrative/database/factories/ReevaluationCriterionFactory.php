<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * @extends Factory<ReevaluationCriterion>
 */
final class ReevaluationCriterionFactory extends Factory
{
    protected $model = ReevaluationCriterion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sort_order' => fake()->numberBetween(1, 50),
            'name' => 'Criterio de prueba '.fake()->unique()->numerify('######'),
            'description' => null,
            'weight' => 25,
            'low_label' => 'Incumple',
            'low_value' => 1,
            'mid_label' => 'Cumple',
            'mid_value' => 4,
            'high_label' => 'Mejora',
            'high_value' => 5,
            'status' => 'active',
        ];
    }
}

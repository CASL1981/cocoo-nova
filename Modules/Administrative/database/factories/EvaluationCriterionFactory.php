<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * @extends Factory<EvaluationCriterion>
 */
final class EvaluationCriterionFactory extends Factory
{
    protected $model = EvaluationCriterion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supply_type' => fake()->randomElement(['good', 'service']),
            'description' => 'Servicio de prueba '.fake()->unique()->numerify('######'),
            'impact' => fake()->randomElement(['high', 'medium', 'low']),
            'follow_up' => 'Evaluación inicial y reevaluación',
            'status' => 'active',
        ];
    }
}

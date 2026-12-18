<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\App\Models\EvaluationLevel;

/** @extends Factory<EvaluationLevel> */
final class EvaluationLevelFactory extends Factory
{
    protected $model = EvaluationLevel::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Nivel '.fake()->unique()->numerify('####'),
            'min_result' => '1.00',
            'max_result' => '5.00',
            'color' => EvaluationLevelColor::Primary,
            'status' => 'active',
        ];
    }
}

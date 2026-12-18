<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Enums\EvaluationLevelColor;
use Modules\HumanResources\App\Enums\EvaluationType;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;

/** @extends Factory<Evaluation> */
final class EvaluationFactory extends Factory
{
    protected $model = Evaluation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $year = (int) fake()->numberBetween(2020, 2025);
        $result = fake()->randomFloat(2, 3, 4);

        return [
            'employee_id' => Employee::factory(),
            'type' => EvaluationType::Annual,
            'period_start' => "{$year}-01-01",
            'period_end' => "{$year}-12-31",
            'evaluated_on' => ($year + 1).'-01-20',
            'result' => $result,
            'interpretation' => 'Aceptable',
            'interpretation_color' => EvaluationLevelColor::Warning,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Enums\CompanyNature;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\WorkExperience;

/** @extends Factory<WorkExperience> */
final class WorkExperienceFactory extends Factory
{
    protected $model = WorkExperience::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-15 years', '-3 years');

        return [
            'employee_id' => Employee::factory(),
            'company' => mb_strtoupper(fake()->company()),
            'nature' => CompanyNature::Private,
            'position' => 'Auxiliar',
            'start_date' => $start->format('Y-m-d'),
            'end_date' => (clone $start)->modify('+2 years')->format('Y-m-d'),
            'salary' => 1750905,
            'reason_for_leaving' => 'Terminación del contrato',
        ];
    }
}

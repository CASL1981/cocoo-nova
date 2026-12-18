<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Employee;

/** @extends Factory<AcademicRecord> */
final class AcademicRecordFactory extends Factory
{
    protected $model = AcademicRecord::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'education_level' => 'Profesional',
            'academic_modality' => 'Presencial',
            'graduated' => true,
            'degree' => 'Químico farmacéutico',
            'institution' => 'Universidad de Ejemplo',
            'duration' => '5 años',
            'completion_date' => fake()->dateTimeBetween('-15 years', '-1 year')->format('Y-m-d'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\FamilyMember;

/** @extends Factory<FamilyMember> */
final class FamilyMemberFactory extends Factory
{
    protected $model = FamilyMember::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'document_type' => 'CC',
            'identification' => (string) fake()->unique()->numberBetween(10000000, 1999999999),
            'name' => mb_strtoupper(fake()->unique()->name()),
            'kinship' => fake()->randomElement(['Hijo(a)', 'Madre', 'Padre', 'Cónyuge o compañero(a)']),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-1 year')->format('Y-m-d'),
            'education_level' => 'Secundaria',
            'occupation' => 'Estudiante',
            'phone' => '300'.fake()->numerify('#######'),
        ];
    }
}

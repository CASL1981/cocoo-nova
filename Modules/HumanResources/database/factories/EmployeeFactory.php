<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use App\Enums\IdentityDocumentType;
use App\Enums\Status;
use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Enums\BloodType;
use Modules\HumanResources\App\Enums\Gender;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Fábrica de empleados (tabla hr_employees): datos ficticios completos, Activo, con un cargo y una sede nuevos.
 *
 * @extends Factory<Employee>
 */
final class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'document_type' => IdentityDocumentType::CitizenshipCard,
            'identification' => fake()->unique()->numerify('10########'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName().' '.fake()->lastName(),
            'email' => fake()->unique()->numerify('empleado######').'@ficticio.test',
            'housing_type' => 'Familiar',
            'residence_municipality_id' => GeographicLocation::factory()->city(),
            'address' => fake()->streetAddress(),
            'stratum' => fake()->numberBetween(1, 4),
            'mobile_phone' => fake()->numerify('300#######'),
            'emergency_phone' => fake()->numerify('310#######'),
            'gender' => fake()->randomElement(Gender::cases()),
            'birth_date' => fake()->dateTimeBetween('-55 years', '-19 years')->format('Y-m-d'),
            'blood_type' => fake()->randomElement(BloodType::cases()),
            'marital_status' => 'Soltero(a)',
            'children_count' => fake()->numberBetween(0, 3),
            'position_id' => HrCharacteristicOption::factory()->position(),
            'service_point_id' => ServicePoint::factory(),
            'status' => Status::Active,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['status' => Status::Inactive]);
    }

    /** Empleado enlazado a un usuario, con su misma identificación, nombres y correo. */
    public function forUser(User $user): self
    {
        return $this->state([
            'user_id' => $user->id, 'identification' => $user->identification, 'first_name' => $user->name,
            'last_name' => $user->lastname, 'email' => $user->email,
        ]);
    }
}

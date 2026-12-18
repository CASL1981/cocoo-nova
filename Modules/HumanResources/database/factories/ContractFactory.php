<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Fábrica de contratos (tabla hr_contracts): término indefinido, activo, con datos ficticios.
 *
 * @extends Factory<Contract>
 */
final class ContractFactory extends Factory
{
    protected $model = Contract::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'identification' => fn (array $attributes) => Employee::query()->whereKey($attributes['employee_id'])->value('identification') ?? '1000000',
            'full_name' => fn (array $attributes) => Employee::query()->whereKey($attributes['employee_id'])->first()?->fullName() ?? 'Empleado Ficticio',
            'contract_type' => ContractType::Indefinite,
            'hiring_date' => fake()->dateTimeBetween('-3 years', '-1 month')->format('Y-m-d'),
            'position_id' => HrCharacteristicOption::factory()->position(),
            'position_name' => fn (array $attributes) => HrCharacteristicOption::query()->whereKey($attributes['position_id'])->value('name') ?? 'Cargo',
            'service_point_id' => ServicePoint::factory(),
            'work_municipality_id' => GeographicLocation::factory()->city(),
            'salary' => fake()->numberBetween(1750905, 6000000),
            'work_schedule' => 'Lunes a viernes',
            'status' => ContractStatus::Active,
        ];
    }

    public function terminated(): self
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContractStatus::Terminated, 'retired_on' => now()->format('Y-m-d'), 'retirement_reason' => 'Renuncia voluntaria',
        ]);
    }

    /** Término fijo de 6 meses con 60 días de prueba. */
    public function fixedTerm(): self
    {
        return $this->state(['contract_type' => ContractType::FixedTerm, 'hiring_date' => '2026-02-01', 'end_date' => '2026-07-31', 'probation_days' => 60]);
    }
}

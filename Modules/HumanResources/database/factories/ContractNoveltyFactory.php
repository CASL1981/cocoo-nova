<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Enums\ArlRiskLevel;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;

/**
 * Fábrica de novedades (tabla hr_contract_novelties): copia las condiciones del contrato, vigente desde su ingreso,
 * con entidades ficticias.
 *
 * @extends Factory<ContractNovelty>
 */
final class ContractNoveltyFactory extends Factory
{
    protected $model = ContractNovelty::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $contract = fn (array $attributes): ?Contract => Contract::query()->whereKey($attributes['contract_id'])->first();

        return [
            'contract_id' => Contract::factory(),
            'starts_on' => fn (array $attributes) => $contract($attributes)?->hiring_date->format('Y-m-d') ?? '2026-01-01',
            'ends_on' => null,
            'position_id' => fn (array $attributes) => $contract($attributes)?->position_id,
            'position_name' => fn (array $attributes) => $contract($attributes)?->position_name ?? 'Cargo',
            'service_point_id' => fn (array $attributes) => $contract($attributes)?->service_point_id,
            'contract_type' => fn (array $attributes) => $contract($attributes)?->contract_type->value,
            'salary' => fn (array $attributes) => $contract($attributes)?->salary ?? 2000000,
            'work_schedule' => 'Lunes a viernes',
            'eps' => 'EPS Ficticia',
            'pension_fund' => 'Fondo de Pensiones Ficticio',
            'severance_fund' => 'Fondo de Cesantías Ficticio',
            'arl' => 'ARL Ficticia',
            'arl_risk_level' => ArlRiskLevel::I,
        ];
    }
}

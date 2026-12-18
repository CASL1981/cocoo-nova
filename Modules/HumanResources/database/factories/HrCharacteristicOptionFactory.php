<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use App\Models\Process;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Fábrica de opciones de las características de Talento Humano (tabla `hr_characteristic_options`).
 *
 * @extends Factory<HrCharacteristicOption>
 */
final class HrCharacteristicOptionFactory extends Factory
{
    protected $model = HrCharacteristicOption::class;

    /**
     * Estado por defecto: opción Activa de una característica nueva (no de cargos), sin proceso ni
     * jefe inmediato. Para un cargo, usar una característica positions() e indicar `process_id`,
     * que SaveHrCharacteristicOption exige en los cargos.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hr_characteristic_id' => HrCharacteristic::factory(),
            'name' => 'Opción '.fake()->unique()->numerify('######'),
            'process_id' => null,
            'parent_id' => null,
            'status' => 'active',
        ];
    }

    /**
     * Cargo del organigrama: opción de la característica positions (se reutiliza si ya existe, porque su código es
     * fijo) con un proceso nuevo.
     */
    public function position(): self
    {
        return $this->state(fn (): array => [
            'hr_characteristic_id' => HrCharacteristic::query()->where('code', HrCharacteristic::POSITIONS_CODE)->value('id')
                ?? HrCharacteristic::factory()->positions()->create()->id,
            'name' => 'Cargo '.fake()->unique()->numerify('######'),
            'process_id' => Process::factory(),
        ]);
    }
}

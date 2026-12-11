<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\HumanResources\App\Models\HrCharacteristic;

/**
 * Fábrica de características de Talento Humano (tabla `hr_characteristics`), separadas de las generales.
 *
 * @extends Factory<HrCharacteristic>
 */
final class HrCharacteristicFactory extends Factory
{
    protected $model = HrCharacteristic::class;

    /**
     * Estado por defecto: lista Activa con nombre y código únicos de 6 dígitos
     * (ej. "Lista 048213" / "list_048213"), sin opciones.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Lista '.fake()->unique()->numerify('######'),
            'code' => 'list_'.fake()->unique()->numerify('######'),
            'status' => 'active',
        ];
    }

    /**
     * Característica de cargos del organigrama (código HrCharacteristic::POSITIONS_CODE): sus opciones
     * exigen proceso y admiten jefe inmediato. Su código es fijo, así que solo se crea una por prueba.
     */
    public function positions(): self
    {
        return $this->state(['name' => 'Cargos', 'code' => HrCharacteristic::POSITIONS_CODE]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\ProviderLegacyUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de años del FO-300-01 del sistema anterior (tabla `provider_legacy_updates`): solo año y
 * fecha de actualización, sin formulario. Se muestran en las cajas "Ver años" del detalle del proveedor.
 *
 * @extends Factory<ProviderLegacyUpdate>
 */
class ProviderLegacyUpdateFactory extends Factory
{
    /**
     * Estado por defecto: un año al azar entre 2018 y 2025 (anterior al sistema nuevo) y una fecha
     * dentro de ese mismo año (ej. año 2023 → fecha entre 2023-01-01 y 2023-12-31).
     */
    public function definition(): array
    {
        $year = fake()->numberBetween(2018, 2025);

        return [
            'provider_id' => Provider::factory(),
            'year' => $year,
            'updated_on' => fake()->dateTimeBetween("{$year}-01-01", "{$year}-12-31")->format('Y-m-d'),
        ];
    }
}

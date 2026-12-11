<?php

namespace Database\Factories;

use App\Enums\Status;
use App\Models\Characteristic;
use App\Models\CharacteristicOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de opciones de una característica general (tabla `characteristic_options`).
 *
 * Si no se indica `characteristic_id`, crea también su característica padre (Activa).
 *
 * @extends Factory<CharacteristicOption>
 */
class CharacteristicOptionFactory extends Factory
{
    /**
     * Estado por defecto: opción Activa de una característica nueva.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Característica padre a la que pertenece la opción.
            'characteristic_id' => Characteristic::factory(),

            // Valor visible de la opción (tres palabras al azar); rango amplio para no agotar
            // unique() en la suite (sección Testing de CLAUDE.md: factories con rangos amplios).
            'name' => fake()->unique()->words(3, true),

            // Estado inicial de la opción.
            'status' => Status::Active,
        ];
    }
}

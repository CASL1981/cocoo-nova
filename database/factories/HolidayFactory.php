<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Holiday;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de festivos (tabla `holidays`) para las pruebas.
 *
 * Los festivos reales se calculan con ColombianHolidays (GenerateColombianHolidays / HolidaySeeder).
 * Ojo: un festivo de la fábrica cuenta como día no hábil en BusinessDays; las pruebas de días
 * hábiles deben fijar la fecha a mano para no depender del azar.
 *
 * @extends Factory<Holiday>
 */
final class HolidayFactory extends Factory
{
    protected $model = Holiday::class;

    /**
     * Estado por defecto: fecha única al azar entre 2000 y 2099 (~36.500 días posibles),
     * guardada como `Y-m-d` porque la columna `date` es única.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => fake()->unique()->dateTimeBetween('2000-01-01', '2099-12-31')->format('Y-m-d'),
            'name' => 'Festivo de prueba '.fake()->unique()->numerify('#####'),
        ];
    }
}

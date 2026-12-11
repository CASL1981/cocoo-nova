<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Status;
use App\Models\Process;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de procesos (tabla `processes`) para las pruebas.
 *
 * @extends Factory<Process>
 */
final class ProcessFactory extends Factory
{
    /**
     * Estado por defecto: proceso Activo sin director (director_id null), así nadie lo aprueba
     * hasta que la prueba asigne uno (Process::isApprover() se basa en el director y sus reemplazos).
     *
     * Nombres ficticios con rango amplio ("Proceso 1" a "Proceso 999999") para no chocar con el
     * índice único; los procesos reales (Gerencia, Administrativo, Comercial...) se siembran en ProcessSeeder.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Proceso '.fake()->unique()->numberBetween(1, 999999),
            'director_id' => null,
            'status' => Status::Active,
        ];
    }

    /** Proceso Inactivo. */
    public function inactive(): static
    {
        return $this->state(fn () => ['status' => Status::Inactive]);
    }
}

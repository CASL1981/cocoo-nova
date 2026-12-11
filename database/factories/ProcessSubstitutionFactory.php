<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubstitutionScope;
use App\Models\Process;
use App\Models\ProcessSubstitution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fábrica de reemplazos de director de proceso (tabla `process_substitutions`).
 *
 * @extends Factory<ProcessSubstitution>
 */
final class ProcessSubstitutionFactory extends Factory
{
    /**
     * Estado por defecto: reemplazo de 15 días con alcance "Todas las funciones" (`all`) para un
     * proceso y un usuario nuevos.
     *
     * Fechas (2026-12-10: antes eran al azar y la vigencia variaba entre ejecuciones): vigente hoy, desde hace
     * 5 días hasta dentro de 10 (ej. hoy 2026-12-10 → 2026-12-05 a 2026-12-20). Para otros casos usar
     * expired() o upcoming().
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'process_id' => Process::factory(),
            'substitute_id' => User::factory(),
            'starts_on' => now()->subDays(5)->toDateString(),
            'ends_on' => now()->addDays(10)->toDateString(),
            'scope' => SubstitutionScope::All,
            'observations' => fake()->optional()->sentence(),
        ];
    }

    /**
     * Alcance "Solo requisiciones" (ej. Financiero por Gerencia): revisa requisiciones pero no
     * aprueba proveedores ni órdenes como director (ProcessSubstitution::covering()).
     */
    public function onlyRequisitions(): static
    {
        return $this->state(fn () => ['scope' => SubstitutionScope::Requisitions]);
    }

    /** Reemplazo que ya terminó (ayer): no aprueba. */
    public function expired(): static
    {
        return $this->state(fn () => ['starts_on' => now()->subDays(20)->toDateString(), 'ends_on' => now()->subDay()->toDateString()]);
    }

    /** Reemplazo que aún no empieza (desde mañana): no aprueba. */
    public function upcoming(): static
    {
        return $this->state(fn () => ['starts_on' => now()->addDay()->toDateString(), 'ends_on' => now()->addDays(15)->toDateString()]);
    }

    /** Asignación permanente: sin fecha de fin. */
    public function permanent(): static
    {
        return $this->state(fn () => ['ends_on' => null]);
    }
}

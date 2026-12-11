<?php

declare(strict_types=1);

namespace Modules\Pharmacy\Database\Factories;

use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Pharmacy\App\Enums\PendingStatus;
use Modules\Pharmacy\App\Enums\PendingType;
use Modules\Pharmacy\App\Models\Pending;

/**
 * Fábrica de encabezados de pendientes de farmacia (tabla `pharmacy_pendings`), sin ítems.
 *
 * @extends Factory<Pending>
 */
class PendingFactory extends Factory
{
    protected $model = Pending::class;

    /**
     * Estado por defecto: pendiente Activo, de tipo al azar (PD/RQ/MI), para una sede nueva y de un
     * solicitante nuevo. El solicitante tiene su propia sede, distinta del destino: como ninguna es la
     * Oficina Principal, las reglas de sede (editar, eliminar, terminar) lo rechazarían; las pruebas de
     * alcance deben alinear `destination_id` con la sede del usuario.
     */
    public function definition(): array
    {
        return [
            'type' => fake()->randomElement(PendingType::cases()),
            // En la app es el texto de una opción de la característica `pending_category`; aquí, dos palabras al azar.
            'category' => fake()->words(2, true),
            'destination_id' => ServicePoint::factory(),
            'reason' => fake()->sentence(4),
            'duration' => fake()->randomElement(['1 mes', '3 meses', 'Indefinido']),
            'observations' => fake()->optional()->paragraph(),
            // EPS, modalidad y forma de facturación son texto plano (no llaves foráneas).
            'eps' => fake()->optional()->company(),
            'contracting_modality' => null,
            'invoicing_method' => null,
            'user_id' => User::factory(),
            // Persona externa que autoriza (texto libre, opcional).
            'manager' => fake()->optional()->name(),
            'status' => PendingStatus::Active,
        ];
    }

    /** Pendiente Terminado: la farmacia ya no lo edita y sus ítems entran a la gestión de Oficina Principal. */
    public function finished(): static
    {
        return $this->state(['status' => PendingStatus::Finished]);
    }
}

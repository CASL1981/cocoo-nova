<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use App\Models\Process;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\ReviewExtension;

/**
 * Fábrica de prórrogas del plazo de revisión de requisiciones (tabla `administrative_review_extensions`).
 *
 * @extends Factory<ReviewExtension>
 */
final class ReviewExtensionFactory extends Factory
{
    protected $model = ReviewExtension::class;

    /**
     * Estado por defecto: prórroga para todo un período y un proceso revisor (sin requisición puntual)
     * hasta hoy + 3 días (ej. hoy 2026-12-10 → 2026-12-13). "Incapacidad" es el texto de una opción
     * de la característica `review_extension_reason`. A diferencia de RequisitionReview::extend(), no
     * amplía `review_deadline_on` de las requisiciones.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Reutiliza el período del mes actual si ya existe (starts_on es único: dos períodos nuevos del mismo
            // mes chocaban, 2026-12-10); si no hay, crea uno con PeriodFactory.
            'period_id' => fn () => Period::query()->whereDate('starts_on', now()->startOfMonth()->toDateString())->value('id') ?? Period::factory(),
            'review_process_id' => Process::factory(),
            'reason' => 'Incapacidad',
            'observations' => fake()->sentence(),
            'ends_on' => now()->addDays(3)->toDateString(),
        ];
    }
}

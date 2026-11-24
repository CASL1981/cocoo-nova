<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Period;

/**
 * Período bimestral que contiene hoy, abierto, que abrió pedidos hace un mes y con el corte en 10 días.
 * Las fechas son relajadas para las pruebas (SavePeriod exige el corte en el mes anterior al inicio).
 *
 * @extends Factory<Period>
 */
final class PeriodFactory extends Factory
{
    protected $model = Period::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::today()->startOfMonth();

        return [
            'name' => Period::nameFor($start, 2),
            'months' => 2,
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->addMonthsNoOverflow(1)->endOfMonth()->toDateString(),
            'opens_on' => CarbonImmutable::today()->subMonthNoOverflow()->toDateString(),
            'cutoff_on' => CarbonImmutable::today()->addDays(10)->toDateString(),
            'review_deadline_on' => CarbonImmutable::today()->addDays(14)->toDateString(),
            'status' => 'open',
        ];
    }

    /** El corte ya pasó (ayer). */
    public function pastCutoff(): static
    {
        return $this->state(fn () => [
            'cutoff_on' => CarbonImmutable::yesterday()->toDateString(),
            'review_deadline_on' => CarbonImmutable::today()->addDays(2)->toDateString(),
        ]);
    }
}

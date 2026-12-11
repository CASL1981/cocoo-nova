<?php

declare(strict_types=1);

namespace Modules\Administrative\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Administrative\App\Models\Period;

/**
 * Período bimestral que contiene hoy, abierto, que abrió pedidos hace un mes y con el corte en 10 días.
 * Las fechas son relajadas para las pruebas (SavePeriod exige el corte en el mes anterior al inicio).
 * Tabla `administrative_periods`.
 *
 * Ojo: `starts_on` es único, así que dos Period::factory() del mismo mes chocan. Las fábricas de requisiciones
 * y prórrogas reutilizan el período del mes actual si ya existe.
 *
 * @extends Factory<Period>
 */
final class PeriodFactory extends Factory
{
    protected $model = Period::class;

    /**
     * Fechas calculadas desde hoy. Ejemplo con hoy = 2026-12-10:
     * - starts_on = 2026-12-01 (primer día del mes actual) y ends_on = 2027-01-31 (fin del mes
     *   siguiente: 2 meses); nombre "DIC 2026–ENE 2027" según Period::nameFor().
     * - opens_on = 2026-11-10 (hoy − 1 mes): ya recibe pedidos y Period::active() lo devuelve.
     * - cutoff_on = 2026-12-20 (hoy + 10 días): acceptsOrdinaryRequisitions() es verdadero.
     * - review_deadline_on = 2026-12-24 (hoy + 14 días): plazo de revisión del director.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::today()->startOfMonth();

        return [
            'name' => Period::nameFor($start, 2),
            'months' => 2,
            'starts_on' => $start->toDateString(),
            // Inicio + 1 mes (sin desbordar) y fin de ese mes = último día del período de 2 meses.
            'ends_on' => $start->addMonthsNoOverflow(1)->endOfMonth()->toDateString(),
            'opens_on' => CarbonImmutable::today()->subMonthNoOverflow()->toDateString(),
            'cutoff_on' => CarbonImmutable::today()->addDays(10)->toDateString(),
            // Días calendario, no hábiles: en pruebas no se usa BusinessDays para no depender de festivos.
            'review_deadline_on' => CarbonImmutable::today()->addDays(14)->toDateString(),
            // Valor crudo de PeriodStatus (Abierto).
            'status' => 'open',
        ];
    }

    /**
     * El corte ya pasó (ayer): ya no se crean requisiciones ordinarias y se puede iniciar la gestión.
     * El plazo de revisión sigue abierto dos días más (hoy + 2), así el director aún puede revisar.
     */
    public function pastCutoff(): static
    {
        return $this->state(fn () => [
            'cutoff_on' => CarbonImmutable::yesterday()->toDateString(),
            'review_deadline_on' => CarbonImmutable::today()->addDays(2)->toDateString(),
        ]);
    }
}

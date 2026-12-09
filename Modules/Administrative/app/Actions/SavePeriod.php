<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Punto único de escritura de los períodos (pantalla y generación del año).
 *
 * - El período empieza el día 1 de un mes y dura `months` (1, 2 o 3) meses completos; el nombre se calcula.
 * - Los pedidos se hacen el mes ANTERIOR al inicio: se reciben desde el día 1 de ese mes (`opens_on`, calculado)
 *   hasta el corte. Corte por defecto: día `cutoff_day` de ese mes, corrido al siguiente día hábil. Plazo de
 *   revisión por defecto: `review_business_days` días hábiles después del corte. Corte y plazo se corrigen a mano.
 * - Reglas: el corte cae en el mes anterior al inicio, la revisión no es anterior al corte y los períodos no se cruzan.
 */
final class SavePeriod
{
    public function __construct(
        private readonly AdministrativeSettings $settings,
        private readonly BusinessDays $businessDays,
    ) {}

    /**
     * Crea o actualiza un período y calcula sus fechas.
     *
     * Ejemplo (frecuencia 2, `cutoff_day` 20, `review_business_days` 5): inicio 01/11/2026 → fin 31/12/2026,
     * nombre "NOV–DIC 2026", apertura 01/10/2026, corte 20/10/2026 (o el siguiente hábil) y plazo de revisión =
     * corte + 5 días hábiles.
     *
     * Si `cutoff_on` o `review_deadline_on` llegan vacíos se calculan por defecto (defaultCutoff() y corte +
     * `review_business_days` hábiles).
     *
     * @param  array{starts_on: string, months: int, cutoff_on?: ?string, review_deadline_on?: ?string}  $data
     * @param  ?Period  $period  período a editar; null = crear uno nuevo
     * @return Period el período guardado
     *
     * @throws ValidationException si cambia inicio o duración con requisiciones, el corte no cae en el mes anterior al
     *                             inicio, el plazo de revisión es anterior al corte, se cruza con otro período o hay un
     *                             período eliminado con requisiciones en la misma fecha de inicio
     */
    public function execute(array $data, ?Period $period = null): Period
    {
        // El inicio siempre se normaliza al día 1 del mes recibido.
        $start = CarbonImmutable::parse($data['starts_on'])->startOfMonth();
        $months = (int) $data['months'];
        // Fin = último día del mes (inicio + meses − 1). Ej. inicio 01/11 y 2 meses → 31/12.
        $end = $start->addMonthsNoOverflow($months - 1)->endOfMonth();

        // Corte y plazo de revisión: el valor digitado o, si llega vacío, el calculado con los parámetros del proceso.
        $cutoff = filled($data['cutoff_on'] ?? null) ? CarbonImmutable::parse((string) $data['cutoff_on']) : $this->defaultCutoff($start);
        $review = filled($data['review_deadline_on'] ?? null)
            ? CarbonImmutable::parse((string) $data['review_deadline_on'])
            : $this->businessDays->addBusinessDays($cutoff, $this->settings->review_business_days);

        // Con requisiciones, el período conserva su inicio y duración (solo se corrigen corte y revisión).
        if ($period?->exists && ($period->starts_on->toDateString() !== $start->toDateString() || $period->months !== $months)
            && $period->requisitions()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'El período ya tiene requisiciones: no se cambia su inicio ni su duración.']);
        }

        $opens = $this->opensOn($start);

        // Rango válido del corte: desde la apertura (día 1 del mes anterior) hasta el día anterior al inicio.
        if ($cutoff->lessThan($opens) || $cutoff->greaterThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['cutoff_on' => 'La fecha de corte debe estar en el mes anterior al inicio del período ('.$opens->format('d/m/Y').' a '.$start->subDay()->format('d/m/Y').').']);
        }

        if ($review->lessThan($cutoff)) {
            throw ValidationException::withMessages(['review_deadline_on' => 'El plazo de revisión no puede ser anterior al corte.']);
        }

        // Dos rangos se cruzan si uno empieza antes de que el otro termine y termina después de que el otro empieza
        // (inicio ≤ fin del otro y fin ≥ inicio del otro). Los eliminados no cuentan (SoftDeletes).
        $overlap = Period::query()
            ->when($period?->exists, fn ($query) => $query->whereKeyNot($period->id))
            ->whereDate('starts_on', '<=', $end->toDateString())
            ->whereDate('ends_on', '>=', $start->toDateString())
            ->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_on' => "El período se cruza con {$overlap->name}."]);
        }

        // Un período eliminado con la misma fecha de inicio (ej. los mensuales borrados al pasar a trimestral) se
        // borra del todo: solo se eliminan períodos sin requisiciones y su fecha de inicio es única en la tabla.
        $trashed = Period::onlyTrashed()
            ->when($period?->exists, fn ($query) => $query->whereKeyNot($period->id))
            ->whereDate('starts_on', $start->toDateString())
            ->first();

        if ($trashed !== null && $trashed->requisitions()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['starts_on' => "Hay un período eliminado con requisiciones que empieza en esa fecha ({$trashed->name}): restáuralo en lugar de crear otro."]);
        }

        $trashed?->forceDelete();

        $period ??= new Period;
        $period->fill([
            'name' => Period::nameFor($start, $months),
            'months' => $months,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'opens_on' => $opens->toDateString(),
            'cutoff_on' => $cutoff->toDateString(),
            'review_deadline_on' => $review->toDateString(),
        ])->save();

        return $period;
    }

    /**
     * Fecha de apertura de pedidos: día 1 del mes anterior al inicio (ej. inicio 01/11/2026 → 01/10/2026).
     *
     * @param  CarbonImmutable  $start  inicio del período
     * @return CarbonImmutable desde esta fecha se reciben los pedidos del período
     */
    public function opensOn(CarbonImmutable $start): CarbonImmutable
    {
        return $start->startOfMonth()->subMonthNoOverflow();
    }

    /**
     * Corte por defecto: día `cutoff_day` del mes anterior al inicio, sin pasar del último día de ese mes (ej. día 31
     * en febrero → 28 o 29), corrido al siguiente día hábil si cae en domingo, festivo o sábado no hábil
     * (BusinessDays::nextBusinessDay).
     *
     * @param  CarbonImmutable  $start  inicio del período
     * @return CarbonImmutable fecha de corte sugerida
     */
    public function defaultCutoff(CarbonImmutable $start): CarbonImmutable
    {
        $month = $this->opensOn($start);

        return $this->businessDays->nextBusinessDay($month->setDay(min($this->settings->cutoff_day, $month->daysInMonth)));
    }
}

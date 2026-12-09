<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\PeriodStatus;
use Modules\Administrative\Database\Factories\PeriodFactory;

/**
 * Período de requisiciones (Administrativo → Períodos).
 *
 * Los pedidos se hacen ANTES de que empiece el período: las requisiciones ordinarias se reciben desde `opens_on`
 * (día 1 del mes anterior al inicio) hasta la fecha de corte (día `cutoff_day` de ese mismo mes); el director
 * revisa hasta el plazo de revisión. Ej. NOV–DIC 2026: pedidos del 01/10 al 20/10/2026. Así nunca hay más de
 * un período recibiendo pedidos. La duración la fija `months` (1, 2 o 3), que también multiplica el tope mensual de cada
 * artículo. Los períodos no se cruzan.
 *
 * Tabla administrative_periods. Las fechas las calcula SavePeriod / GeneratePeriods a partir de
 * AdministrativeSettings (period_months, cutoff_day, review_business_days).
 *
 * @property int $id
 * @property string $name Nombre corto, ej. "NOV–DIC 2026" (nameFor()).
 * @property int $months Duración en meses (1, 2 o 3), copiada del parámetro al crear el período.
 * @property CarbonImmutable $starts_on Primer día del período (único).
 * @property CarbonImmutable $ends_on Último día del período.
 * @property CarbonImmutable $opens_on Día 1 del mes anterior al inicio: desde aquí se reciben pedidos.
 * @property CarbonImmutable $cutoff_on Fecha de corte (último día para enviar requisiciones ordinarias).
 * @property CarbonImmutable $review_deadline_on Plazo de revisión del director (corte + días hábiles de revisión).
 * @property PeriodStatus $status
 */
final class Period extends Model
{
    /** @use HasFactory<PeriodFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Abreviaturas de los meses en español para el nombre del período (índice 0 = enero). */
    private const MONTHS = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];

    protected $table = 'administrative_periods';

    /** Todo período nace Abierto (igual al valor por defecto de la columna). */
    protected $attributes = ['status' => 'open'];

    protected $fillable = ['name', 'months', 'starts_on', 'ends_on', 'opens_on', 'cutoff_on', 'review_deadline_on', 'status'];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'opens_on' => 'immutable_date',
            'cutoff_on' => 'immutable_date',
            'review_deadline_on' => 'immutable_date',
            'status' => PeriodStatus::class,
        ];
    }

    protected static function newFactory(): PeriodFactory
    {
        return PeriodFactory::new();
    }

    /**
     * Requisiciones del período (todas las categorías y tipos).
     *
     * @return HasMany<Requisition, $this>
     */
    public function requisitions(): HasMany
    {
        return $this->hasMany(Requisition::class);
    }

    /**
     * Período de trabajo de hoy: el último que ya abrió pedidos (`opens_on` ≤ hoy), o null.
     * Del 1 al corte es el que recibe pedidos; después del corte sigue siéndolo (revisión y gestión)
     * hasta que abra el siguiente. Ej. el 25/11/2026 es NOV–DIC 2026, que abrió el 01/10.
     */
    public static function active(): ?self
    {
        return self::query()->whereDate('opens_on', '<=', today()->toDateString())->orderByDesc('starts_on')->first();
    }

    /**
     * Se reciben requisiciones ordinarias: estado Abierto y opens_on ≤ hoy ≤ cutoff_on (ambos días incluidos).
     * Ej. NOV–DIC 2026: true del 01/10 al 20/10/2026.
     */
    public function acceptsOrdinaryRequisitions(): bool
    {
        $today = CarbonImmutable::today();

        return $this->status === PeriodStatus::Open && $today->greaterThanOrEqualTo($this->opens_on) && $today->lessThanOrEqualTo($this->cutoff_on);
    }

    /** Ya pasó la fecha de corte (hoy es posterior a cutoff_on; el día del corte todavía no cuenta como pasado). */
    public function cutoffPassed(): bool
    {
        return CarbonImmutable::today()->greaterThan($this->cutoff_on);
    }

    /** El período está cerrado: nada de sus requisiciones se modifica. */
    public function isClosed(): bool
    {
        return $this->status === PeriodStatus::Closed;
    }

    /**
     * Etapa visible: Programado, Abierto, En revisión, Revisión vencida, En gestión o Cerrado.
     *
     * Si el estado guardado no es Abierto se muestra tal cual (En gestión, Cerrado). Si está Abierto, la etapa sale
     * de comparar hoy con las fechas: antes de opens_on → Programado; hasta el corte → Abierto; hasta el plazo de
     * revisión → En revisión; después → Revisión vencida.
     */
    public function phaseLabel(): string
    {
        if ($this->status !== PeriodStatus::Open) {
            return $this->status->label();
        }

        $today = CarbonImmutable::today();

        return match (true) {
            $today->lessThan($this->opens_on) => 'Programado',
            $today->lessThanOrEqualTo($this->cutoff_on) => 'Abierto',
            $today->lessThanOrEqualTo($this->review_deadline_on) => 'En revisión',
            default => 'Revisión vencida',
        };
    }

    /** Clase Bootstrap de la etiqueta de la etapa (phaseLabel()); Programado y cualquier otra usan gris. */
    public function phaseBadgeClass(): string
    {
        return match ($this->phaseLabel()) {
            'Abierto' => 'bg-success',
            'En revisión' => 'bg-info',
            'Revisión vencida' => 'bg-warning text-dark',
            'En gestión' => 'bg-primary',
            'Cerrado' => 'bg-dark',
            default => 'bg-secondary',
        };
    }

    /**
     * Nombre del período a partir de su inicio y meses (ej. "ENE 2026", "ENE–FEB 2026", "ENE–MAR 2026").
     * Mes final = inicio + (meses − 1) sin desbordar el mes. Si el período cruza de año se escriben ambos años:
     * inicio diciembre 2026 con 2 meses → "DIC 2026–ENE 2027".
     */
    public static function nameFor(CarbonInterface $start, int $months): string
    {
        $end = CarbonImmutable::parse($start)->addMonthsNoOverflow($months - 1);
        $first = self::MONTHS[$start->month - 1];

        if ($months === 1) {
            return "{$first} {$start->year}";
        }

        $last = self::MONTHS[$end->month - 1];

        return $start->year === $end->year ? "{$first}–{$last} {$start->year}" : "{$first} {$start->year}–{$last} {$end->year}";
    }
}

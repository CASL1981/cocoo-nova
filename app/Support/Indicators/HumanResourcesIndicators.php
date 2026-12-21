<?php

declare(strict_types=1);

namespace App\Support\Indicators;

use App\Enums\Status;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\Evaluation;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Indicadores del proceso Talento Humano (2026-12-21). Sin datos de salario (decisión del usuario).
 *
 * Planta = empleados activos. Ingresos = contratos con fecha de ingreso en el período; retiros = contratos terminados
 * con fecha de retiro en el período. Rotación = retiros ÷ promedio de la planta con contrato al inicio y al final del
 * período × 100 (con contrato el día d: ingreso ≤ d y sin retiro o retiro ≥ d). Lo que no dice "en el período" es la
 * situación de hoy. La planta es pequeña: las distribuciones se agrupan en memoria (igual en MySQL y SQLite).
 */
final class HumanResourcesIndicators
{
    public const LIST_LIMIT = 10;

    /** Días de anticipación de los contratos a término fijo por vencer (el corto va en la nota). */
    public const EXPIRING_DAYS = 60;

    public const EXPIRING_SOON_DAYS = 30;

    /** Opciones de hr_education_level que no son un nivel de la escala (no superan a un título formal). */
    public const NON_FORMAL_EDUCATION = ['Curso o diplomado'];

    private CarbonImmutable $today;

    /** @var Collection<int, Employee>|null */
    private ?Collection $activeEmployees = null;

    public function __construct(private readonly IndicatorPeriod $period)
    {
        $this->today = CarbonImmutable::today();
    }

    /**
     * Cifras de planta y contratos con el comparativo del período anterior.
     *
     * @return array<string, int|float|null>
     */
    public function staffSummary(): array
    {
        $previous = $this->period->previous();
        $hires = $this->hiresIn($this->period);
        $hiresBefore = $this->hiresIn($previous);
        $retirements = $this->retirementsIn($this->period)->count();
        $retirementsBefore = $this->retirementsIn($previous)->count();
        $turnover = $this->turnover($this->period, $retirements);
        $turnoverBefore = $this->turnover($previous, $retirementsBefore);

        return [
            'active' => $this->activeEmployees()->count(),
            'hires' => $hires,
            'hires_change' => IndicatorPeriod::change($hires, $hiresBefore),
            'retirements' => $retirements,
            'retirements_change' => IndicatorPeriod::change($retirements, $retirementsBefore),
            'turnover' => $turnover,
            'turnover_change' => $turnover === null || $turnoverBefore === null ? null : IndicatorPeriod::change($turnover, $turnoverBefore),
        ];
    }

    /**
     * Situación de hoy de los contratos.
     *
     * @return array<string, int>
     */
    public function contractSummary(): array
    {
        return [
            'active' => Contract::query()->where('status', ContractStatus::Active)->count(),
            'expiring' => $this->expiringQuery(self::EXPIRING_DAYS)->count(),
            'expiring_soon' => $this->expiringQuery(self::EXPIRING_SOON_DAYS)->count(),
            'without_contract' => $this->activeEmployees()->filter(fn (Employee $employee): bool => $employee->activeContract === null)->count(),
            'without_social_security' => Contract::query()->where('status', ContractStatus::Active)
                ->whereDoesntHave('novelties', fn (Builder $query) => $this->currentNovelty($query))->count(),
        ];
    }

    /**
     * Contratos activos por tipo (dona).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function contractsByType(): array
    {
        $counts = Contract::query()->where('status', ContractStatus::Active)->get(['contract_type'])
            ->countBy(fn (Contract $contract): string => $contract->contract_type->value);
        $labels = [];
        $values = [];

        foreach (ContractType::cases() as $type) {
            if (($counts[$type->value] ?? 0) > 0) {
                $labels[] = $type->label();
                $values[] = (int) $counts[$type->value];
            }
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Contratos a término fijo activos que terminan en los próximos 60 días, del más próximo al más lejano.
     *
     * @return list<array{uuid: string, name: string, position: string, end_date: string, days: int}>
     */
    public function expiringList(): array
    {
        return array_values($this->expiringQuery(self::EXPIRING_DAYS)->orderBy('end_date')->limit(self::LIST_LIMIT)
            ->get(['uuid', 'full_name', 'position_name', 'end_date'])
            ->map(fn (Contract $contract): array => [
                'uuid' => $contract->uuid,
                'name' => $contract->full_name,
                'position' => (string) $contract->position_name,
                'end_date' => $contract->end_date?->format('d/m/Y') ?? '',
                'days' => (int) $this->today->diffInDays($contract->end_date ?? $this->today),
            ])->values()->all());
    }

    /**
     * Retiros del período agrupados por motivo (los 10 más frecuentes; barras horizontales).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function retirementReasons(): array
    {
        $counts = $this->retirementsIn($this->period)
            ->countBy(fn (Contract $contract): string => mb_strtoupper(trim((string) $contract->retirement_reason)) ?: 'SIN MOTIVO')
            ->sortDesc()->take(10);

        return $this->pairs($counts->all());
    }

    /**
     * Empleados activos por rango de antigüedad desde el ingreso de su contrato activo (sin contrato: "Sin contrato").
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function seniorityRanges(): array
    {
        $ranges = ['Menos de 1 año' => 0, '1 a 3 años' => 0, '3 a 5 años' => 0, '5 a 10 años' => 0, 'Más de 10 años' => 0, 'Sin contrato' => 0];

        foreach ($this->activeEmployees() as $employee) {
            $hiring = $employee->activeContract?->hiring_date;
            $years = $hiring === null ? null : $hiring->diffInYears($this->today);
            $ranges[match (true) {
                $years === null => 'Sin contrato',
                $years < 1 => 'Menos de 1 año',
                $years < 3 => '1 a 3 años',
                $years < 5 => '3 a 5 años',
                $years < 10 => '5 a 10 años',
                default => 'Más de 10 años',
            }]++;
        }

        return $this->withoutEmpty($ranges, keep: ['Menos de 1 año', '1 a 3 años', '3 a 5 años', '5 a 10 años', 'Más de 10 años']);
    }

    /**
     * Contratos activos con seguridad social vigente por nivel de riesgo ARL (dona).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function arlRiskLevels(): array
    {
        $counts = ContractNovelty::query()
            ->whereHas('contract', fn (Builder $query) => $query->where('status', ContractStatus::Active))
            ->where(fn (Builder $query) => $this->currentNovelty($query))
            ->get(['contract_id', 'arl_risk_level'])->unique('contract_id')
            ->countBy(fn (ContractNovelty $novelty): string => $novelty->arl_risk_level->label())
            ->sortKeys();

        return $this->pairs($counts->all());
    }

    /**
     * Empleados activos por sede (abreviatura, las 12 con más) — barras.
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byServicePoint(): array
    {
        $counts = $this->activeEmployees()
            ->countBy(fn (Employee $employee): string => (string) ($employee->servicePoint->abbreviation ?? $employee->servicePoint->name ?? 'Sin sede'))
            ->sortDesc()->take(12);

        return $this->pairs($counts->all());
    }

    /**
     * Empleados activos por proceso (el del cargo) — barras horizontales.
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byProcess(): array
    {
        $counts = $this->activeEmployees()
            ->countBy(fn (Employee $employee): string => (string) ($employee->position->process->name ?? 'Sin proceso'))
            ->sortDesc();

        return $this->pairs($counts->all());
    }

    /**
     * Empleados activos por sexo (dona).
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byGender(): array
    {
        $counts = $this->activeEmployees()->countBy(fn (Employee $employee): string => $employee->gender?->label() ?? 'Sin dato')->sortKeys();

        return $this->pairs($counts->all());
    }

    /**
     * Empleados activos por rango de edad a hoy.
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function byAgeRange(): array
    {
        $ranges = ['Menos de 25' => 0, '25 a 34' => 0, '35 a 44' => 0, '45 a 54' => 0, '55 o más' => 0, 'Sin dato' => 0];

        foreach ($this->activeEmployees() as $employee) {
            $age = $employee->birth_date?->diffInYears($this->today);
            $ranges[match (true) {
                $age === null => 'Sin dato',
                $age < 25 => 'Menos de 25',
                $age < 35 => '25 a 34',
                $age < 45 => '35 a 44',
                $age < 55 => '45 a 54',
                default => '55 o más',
            }]++;
        }

        return $this->withoutEmpty($ranges, keep: ['Menos de 25', '25 a 34', '35 a 44', '45 a 54', '55 o más']);
    }

    /**
     * Empleados activos por el nivel educativo más alto con título obtenido (orden de la característica
     * hr_education_level: Ninguno → Doctorado; "Curso o diplomado" no entra a la escala). Sin títulos: "Sin registro".
     *
     * @return array{labels: list<string>, values: list<int>}
     */
    public function educationLevels(): array
    {
        $order = HrCharacteristicOption::query()
            ->whereHas('characteristic', fn (Builder $query) => $query->where('code', AcademicRecord::EDUCATION_LEVEL_CODE))
            ->whereNotIn('name', self::NON_FORMAL_EDUCATION)->orderBy('id')->pluck('name')->values()->flip();
        $records = AcademicRecord::query()->where('graduated', true)->whereNotIn('education_level', self::NON_FORMAL_EDUCATION)
            ->whereIn('employee_id', $this->activeEmployees()->modelKeys())->get(['employee_id', 'education_level'])
            ->groupBy('employee_id');
        $counts = [];

        foreach ($this->activeEmployees() as $employee) {
            $highest = $records->get($employee->id)?->sortByDesc(fn (AcademicRecord $record): int => (int) ($order[$record->education_level] ?? -1))->first();
            $level = $highest->education_level ?? 'Sin registro';
            $counts[$level] = ($counts[$level] ?? 0) + 1;
        }

        uksort($counts, fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return $this->pairs($counts);
    }

    /**
     * Empleados activos que cumplen años en el mes elegido (o en el actual si el período es todo el año), por día.
     *
     * @return list<array{id: int, name: string, day: int, age: int, service_point: string}>
     */
    public function birthdays(): array
    {
        $month = $this->birthdayMonth();
        $year = $this->period->year;

        return array_values($this->activeEmployees()
            ->filter(fn (Employee $employee): bool => $employee->birth_date !== null && $employee->birth_date->month === $month)
            ->sortBy(fn (Employee $employee): int => (int) $employee->birth_date?->day)
            ->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'name' => $employee->fullName(),
                'day' => (int) $employee->birth_date?->day,
                'age' => $year - (int) $employee->birth_date?->year,
                'service_point' => (string) ($employee->servicePoint->name ?? ''),
            ])->values()->all());
    }

    /** Mes de los cumpleaños: el elegido o, con "Todo el año", el mes actual. */
    public function birthdayMonth(): int
    {
        return $this->period->month === 0 ? (int) $this->today->month : $this->period->month;
    }

    /**
     * Evaluaciones del período: cantidad y promedio con comparativo, y activos sin evaluación en el año del período.
     *
     * @return array<string, int|float|null>
     */
    public function evaluationSummary(): array
    {
        $previous = $this->period->previous();
        $current = $this->evaluationsIn($this->period);
        $before = $this->evaluationsIn($previous);
        $average = $current->isEmpty() ? null : round((float) $current->avg(fn (Evaluation $evaluation): float => (float) $evaluation->result), 2);
        $averageBefore = $before->isEmpty() ? null : round((float) $before->avg(fn (Evaluation $evaluation): float => (float) $evaluation->result), 2);
        $evaluatedThisYear = Evaluation::query()->whereYear('evaluated_on', $this->period->year)->distinct()->pluck('employee_id')->flip();

        return [
            'count' => $current->count(),
            'count_change' => IndicatorPeriod::change($current->count(), $before->count()),
            'average' => $average,
            'average_change' => $average === null || $averageBefore === null ? null : IndicatorPeriod::change($average, $averageBefore),
            'without_evaluation' => $this->activeEmployees()->reject(fn (Employee $employee): bool => isset($evaluatedThisYear[$employee->id]))->count(),
        ];
    }

    /**
     * Evaluaciones del período por nivel (interpretación copiada al evaluar), con el color del nivel (dona).
     *
     * @return array{labels: list<string>, values: list<int>, colors: list<string>}
     */
    public function evaluationsByLevel(): array
    {
        $groups = $this->evaluationsIn($this->period)->groupBy('interpretation')->sortByDesc(fn (Collection $group): int => $group->count());

        return [
            'labels' => array_values($groups->keys()->map(fn ($key): string => (string) $key)->all()),
            'values' => array_values($groups->map(fn (Collection $group): int => $group->count())->all()),
            'colors' => array_values($groups->map(fn (Collection $group): string => $group->first()?->interpretation_color->value ?? 'secondary')->all()),
        ];
    }

    /**
     * Empleados activos con su sede, cargo (con proceso) y contrato activo, cargados una sola vez.
     *
     * @return Collection<int, Employee>
     */
    private function activeEmployees(): Collection
    {
        return $this->activeEmployees ??= Employee::query()->where('status', Status::Active)
            ->with(['servicePoint:id,name,abbreviation', 'position:id,process_id', 'position.process:id,name', 'activeContract:id,employee_id,hiring_date'])
            ->get(['id', 'first_name', 'last_name', 'gender', 'birth_date', 'service_point_id', 'position_id']);
    }

    private function hiresIn(IndicatorPeriod $period): int
    {
        return Contract::query()->whereBetween('hiring_date', [$period->from->toDateString(), $period->to->toDateString()])->count();
    }

    /** @return Collection<int, Contract> */
    private function retirementsIn(IndicatorPeriod $period): Collection
    {
        return Contract::query()->where('status', ContractStatus::Terminated)
            ->whereBetween('retired_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['id', 'retirement_reason']);
    }

    /** Rotación en % con un decimal; null si no hubo planta con contrato en el período. */
    private function turnover(IndicatorPeriod $period, int $retirements): ?float
    {
        $average = ($this->headcountOn($period->from) + $this->headcountOn($period->to)) / 2;

        return $average > 0 ? round($retirements / $average * 100, 1) : null;
    }

    private function headcountOn(CarbonImmutable $date): int
    {
        $day = $date->toDateString();

        return Contract::query()->where('hiring_date', '<=', $day)
            ->where(fn (Builder $query) => $query->whereNull('retired_on')->orWhere('retired_on', '>=', $day))->count();
    }

    /** @return Builder<Contract> */
    private function expiringQuery(int $days): Builder
    {
        return Contract::query()->where('status', ContractStatus::Active)->where('contract_type', ContractType::FixedTerm)
            // whereDate: compara solo la fecha (SQLite guarda la hora en la columna date).
            ->whereDate('end_date', '>=', $this->today->toDateString())->whereDate('end_date', '<=', $this->today->addDays($days)->toDateString());
    }

    /**
     * Novedad vigente hoy: empezó y no ha terminado.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    private function currentNovelty(Builder $query): void
    {
        $today = $this->today->toDateString();
        $query->where('starts_on', '<=', $today)->where(fn (Builder $inner) => $inner->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    /** @return Collection<int, Evaluation> */
    private function evaluationsIn(IndicatorPeriod $period): Collection
    {
        return Evaluation::query()->whereBetween('evaluated_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->get(['id', 'employee_id', 'result', 'interpretation', 'interpretation_color']);
    }

    /**
     * Quita los rangos en cero que no están en $keep (ej. "Sin dato" solo aparece si hay alguno).
     *
     * @param  array<string, int>  $ranges
     * @param  list<string>  $keep
     * @return array{labels: list<string>, values: list<int>}
     */
    private function withoutEmpty(array $ranges, array $keep): array
    {
        return $this->pairs(array_filter($ranges, fn (int $value, string $label): bool => $value > 0 || in_array($label, $keep, true), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param  array<array-key, int>  $counts
     * @return array{labels: list<string>, values: list<int>}
     */
    private function pairs(array $counts): array
    {
        return ['labels' => array_map(strval(...), array_keys($counts)), 'values' => array_map(intval(...), array_values($counts))];
    }
}

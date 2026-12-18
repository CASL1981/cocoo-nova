<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Livewire\Concerns\ExportsRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Modules\HumanResources\App\Enums\EvaluationType;
use Modules\HumanResources\App\Models\Evaluation;

/**
 * Hoja de vida → Evaluaciones de desempeño (línea de permisos employee-evaluations).
 */
final class EvaluationList extends EmployeeResumeList
{
    use ExportsRows;

    #[Session(key: 'employees.evaluations.filterType-{authId}')]
    public string $filterType = '';

    #[Session(key: 'employees.evaluations.filterInterpretation-{authId}')]
    public string $filterInterpretation = '';

    #[Session(key: 'employees.evaluations.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'employees.evaluations.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'employees.evaluations.sortBy-{authId}')]
    public string $sortBy = 'evaluated_on';

    #[Session(key: 'employees.evaluations.sortDirection-{authId}')]
    public string $sortDirection = 'desc';

    public function title(): string
    {
        return 'Evaluaciones';
    }

    public function module(): string
    {
        return 'employee-evaluations';
    }

    /**
     * Evaluaciones de ESTE empleado (incluidas las eliminadas) con los filtros: alimenta la tabla y la exportación.
     *
     * @return Builder<Evaluation>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Evaluation::query()->withTrashed()->where('employee_id', $this->employeeId));
    }

    /** @return LengthAwarePaginator<int, Evaluation> */
    #[Computed]
    public function lines(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    protected function rowModelClass(): string
    {
        return Evaluation::class;
    }

    protected function eventPrefix(): string
    {
        return 'evaluation';
    }

    public function modalComponent(): string
    {
        return 'humanresources::resume.evaluation-form-modal';
    }

    protected function sortableColumns(): array
    {
        return ['type', 'period_start', 'evaluated_on', 'result', 'interpretation'];
    }

    protected function columns(): array
    {
        return [
            'type' => ['label' => 'Tipo', 'filter' => 'filterType', 'type' => 'select', 'options' => EvaluationType::options(), 'hideable' => false],
            'period_start' => ['label' => 'Período evaluado', 'filter' => null],
            'evaluated_on' => ['label' => 'Fecha de evaluación', 'filter' => null],
            'result' => ['label' => 'Resultado', 'filter' => null],
            'interpretation' => ['label' => 'Interpretación', 'filter' => 'filterInterpretation', 'type' => 'select',
                'options' => $this->interpretationOptions()],
        ];
    }

    public function cells(Model $row): array
    {
        if (! $row instanceof Evaluation) {
            return [];
        }

        return [
            $row->type->label(), $row->periodLabel(), $row->evaluated_on->format('d/m/Y'), $row->result, $row->interpretation,
        ];
    }

    /**
     * Interpretaciones del filtro: las que tienen las evaluaciones de este empleado (incluidos niveles ya cambiados).
     *
     * @return array<string, string>
     */
    private function interpretationOptions(): array
    {
        return Evaluation::query()->withTrashed()->where('employee_id', $this->employeeId)->distinct()->orderBy('interpretation')
            ->pluck('interpretation', 'interpretation')->all();
    }

    protected function exportFileName(): string
    {
        return 'evaluaciones-'.$this->employee->identification;
    }
}

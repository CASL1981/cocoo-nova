<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Livewire\Concerns\ExportsRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Modules\HumanResources\App\Enums\CompanyNature;
use Modules\HumanResources\App\Models\WorkExperience;

/**
 * Hoja de vida → Experiencia laboral. El salario (dato sensible) solo se muestra y exporta con viewSensitive; el
 * tiempo de servicio se calcula de las fechas.
 */
final class WorkExperienceList extends EmployeeResumeList
{
    use ExportsRows;

    #[Session(key: 'employees.experience.filterCompany-{authId}')]
    public string $filterCompany = '';

    #[Session(key: 'employees.experience.filterNature-{authId}')]
    public string $filterNature = '';

    #[Session(key: 'employees.experience.filterPosition-{authId}')]
    public string $filterPosition = '';

    #[Session(key: 'employees.experience.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'employees.experience.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'employees.experience.sortBy-{authId}')]
    public string $sortBy = 'start_date';

    #[Session(key: 'employees.experience.sortDirection-{authId}')]
    public string $sortDirection = 'desc';

    public function title(): string
    {
        return 'Experiencia laboral';
    }

    /**
     * Líneas de ESTE empleado (incluidas las eliminadas) con los filtros: alimenta la tabla y la exportación (RN-17).
     *
     * @return Builder<WorkExperience>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(WorkExperience::query()->withTrashed()->with('municipality.parent')->where('employee_id', $this->employeeId));
    }

    /** @return LengthAwarePaginator<int, WorkExperience> */
    #[Computed]
    public function lines(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    protected function rowModelClass(): string
    {
        return WorkExperience::class;
    }

    protected function eventPrefix(): string
    {
        return 'work-experience';
    }

    public function modalComponent(): string
    {
        return 'humanresources::resume.work-experience-form-modal';
    }

    protected function sortableColumns(): array
    {
        return ['company', 'nature', 'position', 'start_date', 'end_date'];
    }

    protected function columns(): array
    {
        $columns = [
            'company' => ['label' => 'Empresa', 'width' => 'lg', 'filter' => 'filterCompany', 'hideable' => false],
            'nature' => ['label' => 'Naturaleza', 'filter' => 'filterNature', 'type' => 'select', 'options' => CompanyNature::options()],
            'position' => ['label' => 'Cargo', 'width' => 'md', 'filter' => 'filterPosition'],
            'start_date' => ['label' => 'Inicio', 'filter' => null],
            'end_date' => ['label' => 'Retiro', 'filter' => null],
            'service_time' => ['label' => 'Tiempo de servicio', 'filter' => null],
            'contract_type' => ['label' => 'Tipo de contrato', 'filter' => null],
            'municipality' => ['label' => 'Ciudad', 'width' => 'md', 'filter' => null],
            'reason_for_leaving' => ['label' => 'Motivo de retiro', 'width' => 'md', 'filter' => null],
        ];

        if ($this->canViewSensitive) {
            $columns['salary'] = ['label' => 'Salario', 'filter' => null];
        }

        return $columns;
    }

    public function cells(Model $row): array
    {
        if (! $row instanceof WorkExperience) {
            return [];
        }

        $cells = [
            $row->company, $row->nature->label(), $row->position, $row->start_date->format('d/m/Y'),
            $row->end_date?->format('d/m/Y') ?? 'Actual', $row->serviceTime(), $row->contract_type, $row->placeLabel(), $row->reason_for_leaving,
        ];

        return $this->canViewSensitive
            ? [...$cells, $row->salary === null ? null : '$ '.number_format($row->salary, 0, ',', '.')]
            : $cells;
    }

    protected function exportFileName(): string
    {
        return 'experiencia-laboral-'.$this->employee->identification;
    }
}

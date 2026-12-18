<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Livewire\Concerns\ExportsRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Modules\HumanResources\App\Models\AcademicRecord;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Hoja de vida → Información académica.
 */
final class AcademicRecordList extends EmployeeResumeList
{
    use ExportsRows;

    #[Session(key: 'employees.academic.filterLevel-{authId}')]
    public string $filterLevel = '';

    #[Session(key: 'employees.academic.filterDegree-{authId}')]
    public string $filterDegree = '';

    #[Session(key: 'employees.academic.filterInstitution-{authId}')]
    public string $filterInstitution = '';

    #[Session(key: 'employees.academic.filterGraduated-{authId}')]
    public string $filterGraduated = '';

    #[Session(key: 'employees.academic.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'employees.academic.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'employees.academic.sortBy-{authId}')]
    public string $sortBy = 'completion_date';

    #[Session(key: 'employees.academic.sortDirection-{authId}')]
    public string $sortDirection = 'desc';

    public function title(): string
    {
        return 'Información académica';
    }

    /**
     * Líneas de ESTE empleado (incluidas las eliminadas) con los filtros: alimenta la tabla y la exportación (RN-17).
     *
     * @return Builder<AcademicRecord>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(AcademicRecord::query()->withTrashed()->where('employee_id', $this->employeeId));
    }

    /** @return LengthAwarePaginator<int, AcademicRecord> */
    #[Computed]
    public function lines(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    protected function rowModelClass(): string
    {
        return AcademicRecord::class;
    }

    protected function eventPrefix(): string
    {
        return 'academic-record';
    }

    public function modalComponent(): string
    {
        return 'humanresources::resume.academic-record-form-modal';
    }

    protected function sortableColumns(): array
    {
        return ['education_level', 'degree', 'institution', 'graduated', 'completion_date'];
    }

    protected function columns(): array
    {
        return [
            'education_level' => ['label' => 'Nivel educativo', 'filter' => 'filterLevel', 'type' => 'select', 'hideable' => false,
                'options' => HrCharacteristicOption::namesFor(AcademicRecord::EDUCATION_LEVEL_CODE)],
            'degree' => ['label' => 'Título o programa', 'width' => 'lg', 'filter' => 'filterDegree'],
            'institution' => ['label' => 'Institución', 'width' => 'lg', 'filter' => 'filterInstitution'],
            'academic_modality' => ['label' => 'Modalidad', 'filter' => null],
            'graduated' => ['label' => 'Graduado', 'filter' => 'filterGraduated', 'type' => 'select', 'options' => ['1' => 'Sí', '0' => 'No']],
            'completion_date' => ['label' => 'Terminación', 'filter' => null],
            'duration' => ['label' => 'Duración', 'filter' => null],
            'professional_card' => ['label' => 'Tarjeta profesional', 'filter' => null],
        ];
    }

    public function cells(Model $row): array
    {
        if (! $row instanceof AcademicRecord) {
            return [];
        }

        return [
            $row->education_level, $row->degree, $row->institution, $row->academic_modality, $row->graduated ? 'Sí' : 'No',
            $row->completion_date?->format('d/m/Y'), $row->duration, $row->professional_card,
        ];
    }

    protected function exportFileName(): string
    {
        return 'informacion-academica-'.$this->employee->identification;
    }
}

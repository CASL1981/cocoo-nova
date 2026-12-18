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
use Modules\HumanResources\App\Models\FamilyMember;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Hoja de vida → Grupo familiar. La enfermedad (dato sensible) solo se muestra y exporta con viewSensitive.
 */
final class FamilyMemberList extends EmployeeResumeList
{
    use ExportsRows;

    #[Session(key: 'employees.family.filterName-{authId}')]
    public string $filterName = '';

    #[Session(key: 'employees.family.filterIdentification-{authId}')]
    public string $filterIdentification = '';

    #[Session(key: 'employees.family.filterKinship-{authId}')]
    public string $filterKinship = '';

    #[Session(key: 'employees.family.filterEducation-{authId}')]
    public string $filterEducation = '';

    #[Session(key: 'employees.family.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'employees.family.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'employees.family.sortBy-{authId}')]
    public string $sortBy = 'birth_date';

    #[Session(key: 'employees.family.sortDirection-{authId}')]
    public string $sortDirection = 'asc';

    public function title(): string
    {
        return 'Grupo familiar';
    }

    /**
     * Líneas de ESTE empleado (incluidas las eliminadas) con los filtros: alimenta la tabla y la exportación (RN-17).
     *
     * @return Builder<FamilyMember>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(FamilyMember::query()->withTrashed()->where('employee_id', $this->employeeId));
    }

    /** @return LengthAwarePaginator<int, FamilyMember> */
    #[Computed]
    public function lines(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    protected function rowModelClass(): string
    {
        return FamilyMember::class;
    }

    protected function eventPrefix(): string
    {
        return 'family-member';
    }

    public function modalComponent(): string
    {
        return 'humanresources::resume.family-member-form-modal';
    }

    protected function sortableColumns(): array
    {
        return ['name', 'identification', 'kinship', 'birth_date', 'education_level'];
    }

    protected function columns(): array
    {
        $columns = [
            'name' => ['label' => 'Nombre', 'width' => 'lg', 'filter' => 'filterName', 'hideable' => false],
            'identification' => ['label' => 'Identificación', 'filter' => 'filterIdentification'],
            'kinship' => ['label' => 'Parentesco', 'filter' => 'filterKinship', 'type' => 'select',
                'options' => HrCharacteristicOption::namesFor(FamilyMember::KINSHIP_CODE)],
            'birth_date' => ['label' => 'Nacimiento', 'filter' => null],
            'age' => ['label' => 'Edad', 'filter' => null],
            'education_level' => ['label' => 'Nivel educativo', 'filter' => 'filterEducation', 'type' => 'select',
                'options' => HrCharacteristicOption::namesFor(AcademicRecord::EDUCATION_LEVEL_CODE)],
            'occupation' => ['label' => 'Ocupación', 'width' => 'md', 'filter' => null],
            'phone' => ['label' => 'Teléfono', 'filter' => null],
        ];

        if ($this->canViewSensitive) {
            $columns['illness'] = ['label' => 'Enfermedad', 'width' => 'md', 'filter' => null];
        }

        return $columns;
    }

    public function cells(Model $row): array
    {
        if (! $row instanceof FamilyMember) {
            return [];
        }

        $cells = [
            $row->name, $row->identification ? ($row->document_type?->value.' '.$row->identification) : null, $row->kinship,
            $row->birth_date->format('d/m/Y'), (string) $row->age(), $row->education_level, $row->occupation, $row->phone,
        ];

        return $this->canViewSensitive ? [...$cells, $row->illness] : $cells;
    }

    protected function exportFileName(): string
    {
        return 'grupo-familiar-'.$this->employee->identification;
    }
}

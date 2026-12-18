<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Resume;

use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\HumanResources\App\Models\Employee;

/**
 * Pestaña de la hoja de vida (grupo familiar, experiencia, información académica, evaluaciones): listado estándar de las líneas de
 * UN empleado, con su modal, eliminar/restaurar, auditoría y una exportación que solo trae las de ese empleado
 * (RN-17; baseQuery filtra siempre por employee_id, también con la búsqueda: regresión de D-01).
 *
 * La subclase usa ExportsRows, define baseQuery() (siempre where employee_id) y lines() (#[Computed]), y declara sus filtros, perPage, hiddenColumns, sortBy y sortDirection con #[Session] propios, y define
 * el modelo, las columnas, las celdas y la exportación. Las columnas sensibles solo aparecen con viewSensitive.
 *
 * @property-read Employee $employee
 * @property-read bool $canViewSensitive
 * @property-read LengthAwarePaginator<int, Model> $lines
 */
abstract class EmployeeResumeList extends Component
{
    use HasAuthScopedSession, HasBulkRowActions, HasColumnFilters, HasColumnVisibility, HasSortableColumns,
        Notifies, WithPagination;

    // Empleado de la hoja de vida; lo fija la página al montar el componente.
    #[Locked]
    public int $employeeId;

    // Valores por defecto; cada pestaña los redeclara con su clave de sesión (#[Session]).
    public int $perPage = 10;

    /** @var list<string> */
    public array $hiddenColumns = [];

    public string $sortBy = '';

    public string $sortDirection = 'asc';

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        Gate::authorize('viewAny', $this->rowModelClass());
    }

    /** Título de la pestaña (ej. "Grupo familiar"). */
    abstract public function title(): string;

    /** Línea de permisos de la pestaña (botones de <x-table.actions>); las evaluaciones usan employee-evaluations. */
    public function module(): string
    {
        return 'employees';
    }

    /** Prefijo de los eventos del modal: open-{prefix}-create, open-{prefix}-edit y {prefix}-saved. */
    abstract protected function eventPrefix(): string;

    /** Componente Livewire del modal (ej. humanresources::resume.family-member-form-modal). */
    abstract public function modalComponent(): string;

    /**
     * Valores de cada celda de la fila, en el orden de columns() (texto ya formateado; null = guion).
     *
     * @return list<string|null>
     */
    abstract public function cells(Model $row): array;

    /**
     * Líneas del empleado con los filtros (la subclase la implementa con su modelo).
     *
     * @return Builder<covariant Model>
     */
    abstract protected function baseQuery(): Builder;

    #[Computed]
    public function employee(): Employee
    {
        return Employee::query()->findOrFail($this->employeeId);
    }

    /** Quien consulta ve los datos sensibles (enfermedad, salario): employees-process. */
    #[Computed]
    public function canViewSensitive(): bool
    {
        return Gate::allows('viewSensitive', Employee::class);
    }

    /** La hoja de vida admite cambios: empleado activo (RN-04). */
    #[Computed]
    public function editable(): bool
    {
        return $this->employee->isActive();
    }

    protected function computedRowsProperty(): string
    {
        return 'lines';
    }

    public function refreshLines(): void
    {
        unset($this->lines);
    }

    public function createEvent(): string
    {
        return 'open-'.$this->eventPrefix().'-create';
    }

    public function editEvent(): string
    {
        return 'open-'.$this->eventPrefix().'-edit';
    }

    /** @return array<string, string> */
    protected function getListeners(): array
    {
        return [$this->eventPrefix().'-saved' => 'refreshLines'];
    }

    /** @return list<string> */
    protected function exportHeadings(): array
    {
        return [...array_column($this->columns(), 'label'), 'Eliminado'];
    }

    /** @return list<mixed> */
    protected function exportRow(Model $row): array
    {
        return [...$this->cells($row), method_exists($row, 'trashed') && $row->trashed() ? 'Sí' : 'No'];
    }

    public function render(): View
    {
        return view('humanresources::livewire.resume.employee-resume-list');
    }
}

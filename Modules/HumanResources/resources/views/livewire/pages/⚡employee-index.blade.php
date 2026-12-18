<?php

use App\Contracts\RowImporter;
use App\Enums\Status;
use App\Enums\UserStatus;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
use App\Models\Process;
use App\Models\ServicePoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Imports\EmployeeImporter;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Talento Humano → Empleados: personas que trabajan en la organización, independientes de los usuarios del sistema.
 * El cargo del empleado es el que ven las firmas y los avisos del usuario enlazado (misma identificación).
 * Los empleados no se eliminan: se inactivan (por defecto el listado muestra solo los activos).
 */
new #[Layout('layouts.app')] #[Title('Empleados')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, ImportsRows, Notifies {
            HasBulkRowActions::toggleSelected as private toggleSelectedRows;
        }

    #[Session(key: 'employees.index.filterIdentification-{authId}')] public string $filterIdentification = '';
    #[Session(key: 'employees.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'employees.index.filterPosition-{authId}')] public string $filterPosition = '';
    #[Session(key: 'employees.index.filterProcess-{authId}')] public string $filterProcess = '';
    #[Session(key: 'employees.index.filterServicePoint-{authId}')] public string $filterServicePoint = '';
    #[Session(key: 'employees.index.filterMobile-{authId}')] public string $filterMobile = '';
    #[Session(key: 'employees.index.filterEmail-{authId}')] public string $filterEmail = '';
    #[Session(key: 'employees.index.filterUser-{authId}')] public string $filterUser = '';
    #[Session(key: 'employees.index.filterStatus-{authId}')] public string $filterStatus = 'active';
    #[Session(key: 'employees.index.perPage-{authId}')] public int $perPage = 50;
    #[Session(key: 'employees.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'employees.index.sortBy-{authId}')] public string $sortBy = 'last_name';
    #[Session(key: 'employees.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    protected function rowModelClass(): string { return Employee::class; }
    protected function computedRowsProperty(): string { return 'employees'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', Employee::class);
    }

    /** Abre la hoja de vida del único empleado seleccionado. */
    public function openResume(): void
    {
        $ids = $this->selectedIds();

        if (count($ids) !== 1) {
            $this->toastError('Selecciona un solo empleado para ver su hoja de vida.');

            return;
        }

        $this->redirectRoute('employees.show', ['employee' => $ids[0]], navigate: true);
    }

    /** Consulta base del listado y la exportación, con cargo (y su proceso), sede y usuario enlazado. */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Employee::query()->with([
            'position:id,name,process_id', 'position.process:id,name', 'servicePoint:id,code,name', 'user:id,email',
        ]));
    }

    #[Computed]
    public function employees(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Activar / inactivar en lote; inactivar (retiro) inactiva también el usuario del sistema y se avisa cuántos. */
    public function toggleSelected(): void
    {
        // RN-05: no se retira (inactiva) un empleado con contrato activo: primero se termina el contrato.
        $withContract = Employee::query()->whereKey($this->selectedIds())->where('status', Status::Active)
            ->whereHas('contracts', fn (Builder $query) => $query->where('status', ContractStatus::Active))->count();

        if ($withContract > 0) {
            $this->toastError("{$withContract} empleado(s) tienen un contrato activo: termínalo en Talento Humano → Contratos antes de inactivarlo(s).");
        }

        // Reingreso: no se reactiva un empleado cuyo correo institucional ya es de otro empleado activo.
        $emailTaken = Employee::query()->whereKey($this->selectedIds())->where('status', Status::Inactive)->whereNotNull('institutional_email')->get()
            ->map(fn (Employee $employee): ?string => ($holder = $employee->institutionalEmailHolder())
                ? "{$employee->fullName()} ({$employee->institutional_email} es de {$holder->fullName()})" : null)
            ->filter();

        if ($emailTaken->isNotEmpty()) {
            $this->toastError('No se reactiva(n) porque su correo institucional ya lo usa otro empleado activo: '.$emailTaken->implode('; ')
                .'. Edita el empleado y cambia o quita el correo institucional; después actívalo.');
        }

        // Los ids se toman antes: la acción en lote limpia la selección.
        $userIds = Employee::query()->whereKey($this->selectedIds())->whereNotNull('user_id')->pluck('user_id');
        $users = fn (): int => User::query()->where('status', UserStatus::Active)->whereIn('id', $userIds)->count();
        $activeBefore = $users();

        $this->toggleSelectedRows();

        if (($inactivated = $activeBefore - $users()) > 0) {
            $this->toastSuccess("Se inactivó el usuario del sistema de {$inactivated} empleado(s) retirado(s).");
        }
    }

    #[On('employee-saved')]
    public function refreshEmployees(): void
    {
        unset($this->employees);
    }

    /** Nombre: por palabras en nombres, apellidos o identificación (Employee::search()). */
    public function filterByName(Builder $query, string $value): void
    {
        $query->search($value);
    }

    /** Proceso: el del cargo del empleado. */
    public function filterByProcess(Builder $query, string $value): void
    {
        $query->whereHas('position', fn (Builder $position) => $position->where('process_id', (int) $value));
    }

    /** Usuario: "yes" = enlazado a un usuario del sistema, "no" = sin usuario. */
    public function filterByUser(Builder $query, string $value): void
    {
        $value === 'yes' ? $query->whereNotNull('user_id') : $query->whereNull('user_id');
    }

    protected function sortableColumns(): array
    {
        return ['identification', 'last_name', 'position_id', 'service_point_id', 'mobile_phone', 'email', 'status'];
    }

    protected function sortExpressions(): array
    {
        return [
            'last_name' => ['last_name', 'first_name'],
            'position_id' => HrCharacteristicOption::query()->select('name')->whereColumn('hr_characteristic_options.id', 'hr_employees.position_id'),
            'service_point_id' => ServicePoint::query()->select('code')->whereColumn('service_points.id', 'hr_employees.service_point_id'),
        ];
    }

    protected function importer(): RowImporter
    {
        return new EmployeeImporter;
    }

    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->employees);
    }

    protected function exportFileName(): string { return 'empleados'; }

    protected function exportHeadings(): array
    {
        return ['Tipo de documento', 'Identificación', 'Apellidos', 'Nombres', 'Cargo', 'Proceso', 'Sede', 'Celular',
            'Teléfono de emergencia', 'Correo', 'Usuario del sistema', 'Estado'];
    }

    /** Solo datos de contacto y laborales: la hoja de vida y los datos sensibles no se exportan desde el listado. */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof Employee) {
            return [];
        }

        return [
            $row->document_type->value, $row->identification, $row->last_name, $row->first_name, $row->position?->name,
            $row->position?->process?->name, $row->servicePoint?->code, $row->mobile_phone, $row->emergency_phone, $row->email,
            $row->user_id ? 'Sí' : 'No', $row->status->label(),
        ];
    }

    /** Fuente única de verdad: encabezado, filtro y orden de cada columna. */
    protected function columns(): array
    {
        $positions = HrCharacteristicOption::query()
            ->whereHas('characteristic', fn (Builder $query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->orderBy('name')->pluck('name', 'id')->all();

        return [
            'identification' => ['label' => 'Identificación', 'filter' => 'filterIdentification', 'hideable' => false],
            'last_name' => ['label' => 'Empleado', 'width' => 'lg', 'filter' => 'filterName', 'query' => 'filterByName', 'hideable' => false],
            'position_id' => ['label' => 'Cargo', 'width' => 'lg', 'filter' => 'filterPosition', 'type' => 'select', 'options' => $positions],
            'process' => ['label' => 'Proceso', 'width' => 'md', 'filter' => 'filterProcess', 'type' => 'select',
                'options' => Process::query()->orderBy('name')->pluck('name', 'id')->all(), 'query' => 'filterByProcess'],
            'service_point_id' => ['label' => 'Sede', 'filter' => 'filterServicePoint', 'type' => 'select',
                'options' => ServicePoint::query()->orderBy('code')->pluck('code', 'id')->all()],
            'mobile_phone' => ['label' => 'Celular', 'filter' => 'filterMobile'],
            'email' => ['label' => 'Correo', 'width' => 'md', 'filter' => 'filterEmail'],
            'user' => ['label' => 'Usuario', 'filter' => 'filterUser', 'type' => 'select', 'options' => ['yes' => 'Sí', 'no' => 'No'], 'query' => 'filterByUser'],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Empleados</h4>
            <p class="text-muted small mb-0">Talento Humano · Personas que trabajan en la organización, su cargo y su sede. Los empleados no se eliminan: se inactivan.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->employees" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="employees" :model-class="Employee::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-employee-create" edit-event="open-employee-edit" edit-param="employeeId"
                                     :deletable="false" :restorable="false"
                                     importable :import-errors="$importErrors" import-key-label="Identificación">
                        {{-- Hoja de vida del empleado seleccionado (grupo familiar, experiencia, académica, demográficos). --}}
                        <x-tooltip text="Hoja de vida (selecciona uno)">
                            <button type="button" id="employees-resume" wire:click="openResume" class="btn btn-sm btn-outline-primary btn-table-icon"
                                    aria-label="Hoja de vida" @disabled(count($selected) !== 1)><i class="bi bi-person-lines-fill"></i></button>
                        </x-tooltip>
                        {{-- Contrato nuevo para el empleado marcado (activo y sin contrato activo; fase 4). --}}
                        @can('create', Contract::class)
                            <x-tooltip text="Nuevo contrato (selecciona uno activo)">
                                <button type="button" id="employees-contract" class="btn btn-sm btn-outline-primary btn-table-icon" aria-label="Nuevo contrato"
                                        @disabled(count($selected) !== 1)
                                        @if (count($selected) === 1) wire:click="$dispatch('open-contract-create', { employeeId: {{ (int) $selected[0] }} })" @endif>
                                    <i class="bi bi-file-earmark-plus"></i></button>
                            </x-tooltip>
                        @endcan
                    </x-table.actions>
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->employees->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->employees->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->employees->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->employees as $employee)
                    <tr wire:key="employee-{{ $employee->id }}" class="{{ $this->rowStatusClass($employee) }}">
                        <x-table.row-checkbox :id="$employee->id" :selected="$selected" />
                        <td class="text-nowrap">{{ $employee->document_type->value }} {{ $employee->identification }}</td>
                        <td><a href="{{ route('employees.show', $employee) }}" wire:navigate wire:click.stop class="link-body-emphasis">{{ $employee->last_name }} {{ $employee->first_name }}</a></td>
                        <td>{{ $employee->position?->name }}</td>
                        <td>{{ $employee->position?->process?->name }}</td>
                        <td class="text-nowrap">{{ $employee->servicePoint?->code }}</td>
                        <td class="text-nowrap">{{ $employee->mobile_phone }}</td>
                        <td>{{ $employee->email }}</td>
                        <td class="text-center">
                            @if ($employee->user_id)
                                <i class="bi bi-person-check text-success" aria-label="Enlazado a un usuario"></i>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-center"><span class="badge {{ $employee->status->badgeClass() }}">{{ $employee->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:humanresources::employees.employee-form-modal />
    @can('create', Contract::class)
        <livewire:humanresources::contracts.contract-form-modal />
    @endcan
</div>

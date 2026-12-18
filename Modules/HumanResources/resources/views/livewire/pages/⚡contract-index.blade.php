<?php

use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Models\ServicePoint;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\HumanResources\App\Actions\ContractWorkflow;
use Modules\HumanResources\App\Enums\ContractStatus;
use Modules\HumanResources\App\Enums\ContractType;
use Modules\HumanResources\App\Models\Contract;

/**
 * Talento Humano → Contratos (ruta employee-contracts.index; fase 4): contratos de trabajo de los empleados. Crear,
 * editar (solo activos), terminar, reabrir, ver el detalle, auditoría y exportación. Los contratos no se eliminan.
 * Por defecto muestra solo los activos. El salario (columna y exportación) solo con employees-process.
 */
new #[Layout('layouts.app')] #[Title('Contratos')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'employee-contracts.index.filterIdentification-{authId}')] public string $filterIdentification = '';
    #[Session(key: 'employee-contracts.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'employee-contracts.index.filterType-{authId}')] public string $filterType = '';
    #[Session(key: 'employee-contracts.index.filterPosition-{authId}')] public string $filterPosition = '';
    #[Session(key: 'employee-contracts.index.filterServicePoint-{authId}')] public string $filterServicePoint = '';
    #[Session(key: 'employee-contracts.index.filterHiring-{authId}')] public string $filterHiring = '';
    #[Session(key: 'employee-contracts.index.filterEnd-{authId}')] public string $filterEnd = '';
    #[Session(key: 'employee-contracts.index.filterStatus-{authId}')] public string $filterStatus = 'active';
    #[Session(key: 'employee-contracts.index.perPage-{authId}')] public int $perPage = 50;
    #[Session(key: 'employee-contracts.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'employee-contracts.index.sortBy-{authId}')] public string $sortBy = 'hiring_date';
    #[Session(key: 'employee-contracts.index.sortDirection-{authId}')] public string $sortDirection = 'desc';

    protected function rowModelClass(): string { return Contract::class; }
    protected function computedRowsProperty(): string { return 'contracts'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', Contract::class);
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Contract::query()->with('servicePoint:id,code,name'));
    }

    #[Computed]
    public function contracts(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Ver el salario: dato sensible (employees-process). */
    #[Computed]
    public function canViewSalary(): bool
    {
        return Gate::allows('viewSalary', Contract::class);
    }

    /** El contrato marcado, si hay uno solo. */
    private function singleSelected(): ?Contract
    {
        $ids = $this->selectedIds();

        return count($ids) === 1 ? Contract::query()->find($ids[0]) : null;
    }

    /** Abre el detalle del único contrato marcado. */
    public function openDetail(): void
    {
        $contract = $this->singleSelected();

        if ($contract === null) {
            $this->toastError('Selecciona un solo contrato.');

            return;
        }

        $this->redirectRoute('employee-contracts.show', ['contract' => $contract->uuid], navigate: true);
    }

    /** Abre el modal de terminar del único contrato marcado (activo). */
    public function terminateSelected(): void
    {
        $contract = $this->singleSelected();

        if ($contract === null || ! $contract->isActive()) {
            $this->toastError('Selecciona un solo contrato activo.');

            return;
        }

        $this->dispatch('open-contract-terminate', contractId: $contract->id);
    }

    /** Reabre el único contrato marcado (terminado), si el empleado sigue activo y sin otro contrato activo. */
    public function reopenSelected(ContractWorkflow $workflow): void
    {
        $contract = $this->singleSelected();

        if ($contract === null) {
            $this->toastError('Selecciona un solo contrato terminado.');

            return;
        }

        Gate::authorize('reopen', $contract);

        try {
            $workflow->reopen($contract);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first() ?? 'No se pudo reabrir el contrato.');

            return;
        }

        $this->clearSelection();
        unset($this->contracts);
        $this->toastSuccess('Contrato reabierto');
    }

    #[On('contract-saved')]
    public function refreshContracts(): void
    {
        unset($this->contracts);
    }

    /** Empleado: por palabras en el nombre copiado al contrato. */
    public function filterByName(Builder $query, string $value): void
    {
        foreach (preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where('full_name', 'like', '%'.addcslashes($word, '%_\\').'%');
        }
    }

    protected function sortableColumns(): array
    {
        return ['identification', 'full_name', 'contract_type', 'position_name', 'service_point_id', 'hiring_date', 'end_date', 'salary', 'status'];
    }

    protected function sortExpressions(): array
    {
        return ['service_point_id' => ServicePoint::query()->select('code')->whereColumn('service_points.id', 'hr_contracts.service_point_id')];
    }

    protected function exportFileName(): string { return 'contratos'; }

    protected function exportHeadings(): array
    {
        return array_values(array_filter(['Identificación', 'Empleado', 'Tipo de contrato', 'Cargo', 'Sede', 'Fecha de ingreso', 'Fecha de terminación',
            'Período de prueba (días)', $this->canViewSalary ? 'Salario' : null, 'Jornada', 'Labor contratada', 'Estado', 'Fecha de retiro', 'Motivo del retiro']));
    }

    protected function exportRow(Model $row): array
    {
        if (! $row instanceof Contract) {
            return [];
        }

        $values = [
            $row->identification, $row->full_name, $row->contract_type->label(), $row->position_name, $row->servicePoint->code,
            $row->hiring_date->format('d/m/Y'), $row->end_date?->format('d/m/Y'), $row->probation_days,
        ];

        if ($this->canViewSalary) {
            $values[] = $row->salary;
        }

        return [...$values, $row->work_schedule, $row->job, $row->status->label(), $row->retired_on?->format('d/m/Y'), $row->retirement_reason];
    }

    /** Fuente única de verdad: encabezado, filtro y orden de cada columna. El salario solo con employees-process. */
    protected function columns(): array
    {
        $columns = [
            'identification' => ['label' => 'Identificación', 'filter' => 'filterIdentification', 'hideable' => false],
            'full_name' => ['label' => 'Empleado', 'width' => 'lg', 'filter' => 'filterName', 'query' => 'filterByName', 'hideable' => false],
            'contract_type' => ['label' => 'Tipo', 'width' => 'md', 'filter' => 'filterType', 'type' => 'select', 'options' => ContractType::options()],
            'position_name' => ['label' => 'Cargo', 'width' => 'lg', 'filter' => 'filterPosition'],
            'service_point_id' => ['label' => 'Sede', 'filter' => 'filterServicePoint', 'type' => 'select',
                'options' => ServicePoint::query()->orderBy('code')->pluck('code', 'id')->all()],
            'hiring_date' => ['label' => 'Ingreso', 'filter' => 'filterHiring'],
            'end_date' => ['label' => 'Terminación', 'filter' => 'filterEnd'],
        ];

        if ($this->canViewSalary) {
            $columns['salary'] = ['label' => 'Salario', 'filter' => null];
        }

        return [...$columns, 'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => ContractStatus::options()]];
    }
};
?>

@php($selectedContract = count($selected) === 1 ? Contract::query()->find($selected[0]) : null)

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Contratos</h4>
            <p class="text-muted small mb-0">Talento Humano · Contratos de trabajo de los empleados. Un solo contrato activo por empleado; los contratos no se eliminan: se terminan.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->contracts" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="employee-contracts" :model-class="Contract::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-contract-create" edit-event="open-contract-edit" edit-param="contractId"
                                     :deletable="false" :restorable="false">
                        <x-tooltip text="Ver detalle (selecciona uno)">
                            <button type="button" id="contracts-detail" wire:click="openDetail" class="btn btn-sm btn-outline-primary btn-table-icon"
                                    aria-label="Ver detalle" @disabled(count($selected) !== 1)><i class="bi bi-eye"></i></button>
                        </x-tooltip>
                        @can('employee-contracts-process')
                            <x-tooltip text="Terminar contrato (selecciona uno activo)">
                                <button type="button" id="contracts-terminate" wire:click="terminateSelected" class="btn btn-sm btn-outline-danger btn-table-icon"
                                        aria-label="Terminar contrato" @disabled(! $selectedContract?->isActive())><i class="bi bi-door-closed"></i></button>
                            </x-tooltip>
                        @endcan
                        @can('employee-contracts-reverse')
                            <x-tooltip text="Reabrir contrato (selecciona uno terminado)">
                                <button type="button" id="contracts-reopen" class="btn btn-sm btn-outline-secondary btn-table-icon" aria-label="Reabrir contrato"
                                        @disabled($selectedContract === null || $selectedContract->isActive())
                                        x-on:click="confirmAction({ title: '¿Reabrir el contrato?', text: 'Vuelve a Activo y se borran la fecha y el motivo del retiro.', confirmButtonText: 'Reabrir' }).then(() => $wire.reopenSelected()).catch(() => {})">
                                    <i class="bi bi-arrow-counterclockwise"></i></button>
                            </x-tooltip>
                        @endcan
                    </x-table.actions>
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->contracts->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->contracts->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->contracts->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->contracts as $contract)
                    <tr wire:key="contract-{{ $contract->id }}" @class(['table-warning' => ! $contract->isActive()])>
                        <x-table.row-checkbox :id="$contract->id" :selected="$selected" />
                        <td class="text-nowrap">{{ $contract->identification }}</td>
                        <td><a href="{{ route('employee-contracts.show', $contract) }}" wire:navigate wire:click.stop class="link-body-emphasis">{{ $contract->full_name }}</a></td>
                        <td>{{ $contract->contract_type->label() }}</td>
                        <td>{{ $contract->position_name }}</td>
                        <td class="text-nowrap">{{ $contract->servicePoint->code }}</td>
                        <td class="text-nowrap">{{ $contract->hiring_date->format('d/m/Y') }}</td>
                        <td class="text-nowrap">{{ $contract->end_date?->format('d/m/Y') ?? '-' }}</td>
                        @if ($this->canViewSalary)
                            <td class="text-end text-nowrap">$ {{ number_format($contract->salary, 0, ',', '.') }}</td>
                        @endif
                        <td class="text-center"><span class="badge {{ $contract->status->badgeClass() }}">{{ $contract->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $this->canViewSalary ? 10 : 9 }}" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:humanresources::contracts.contract-form-modal />
    <livewire:humanresources::contracts.contract-terminate-modal />
</div>

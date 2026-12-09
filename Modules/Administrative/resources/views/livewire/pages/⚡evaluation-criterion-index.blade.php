<?php

use App\Contracts\RowImporter;
use App\Enums\Status;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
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
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Enums\SupplyType;
use Modules\Administrative\App\Imports\EvaluationCriterionImporter;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Administrativo → Evaluación de proveedores → Criterios de evaluación: catálogo del FO-400-37 (bienes y servicios
 * con su impacto y su seguimiento). Cada proveedor administrativo tiene uno; el que está en uso no se elimina.
 */
new #[Layout('layouts.app')] #[Title('Criterios de evaluación')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, ImportsRows, Notifies;

    #[Session(key: 'provider-evaluation-criteria.index.filterSupplyType-{authId}')] public string $filterSupplyType = '';
    #[Session(key: 'provider-evaluation-criteria.index.filterDescription-{authId}')] public string $filterDescription = '';
    #[Session(key: 'provider-evaluation-criteria.index.filterImpact-{authId}')] public string $filterImpact = '';
    #[Session(key: 'provider-evaluation-criteria.index.filterFollowUp-{authId}')] public string $filterFollowUp = '';
    #[Session(key: 'provider-evaluation-criteria.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'provider-evaluation-criteria.index.perPage-{authId}')] public int $perPage = 50;
    #[Session(key: 'provider-evaluation-criteria.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'provider-evaluation-criteria.index.sortBy-{authId}')] public string $sortBy = 'description';
    #[Session(key: 'provider-evaluation-criteria.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    protected function rowModelClass(): string { return EvaluationCriterion::class; }
    protected function computedRowsProperty(): string { return 'criteria'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', EvaluationCriterion::class);
    }

    /** Consulta base del listado y la exportación, incluidos los eliminados, con los proveedores que lo usan. */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(EvaluationCriterion::query()->withTrashed()->withCount('linkages'));
    }

    #[Computed]
    public function criteria(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    #[On('evaluation-criterion-saved')]
    public function refreshCriteria(): void
    {
        unset($this->criteria);
    }

    /** "Proveedores" es un conteo: no se ordena ni se filtra. */
    protected function sortableColumns(): array
    {
        return array_values(array_diff(array_keys($this->columns()), ['providers']));
    }

    protected function importer(): RowImporter
    {
        return new EvaluationCriterionImporter;
    }

    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->criteria);
    }

    protected function exportFileName(): string { return 'criterios-evaluacion-proveedores'; }

    protected function exportHeadings(): array
    {
        return ['Tipo de proveedor', 'Descripción del bien o servicio', 'Impacto del proveedor', 'Puntaje', 'Seguimiento y control',
            'Proveedores', 'Estado', 'Eliminado'];
    }

    /** @param EvaluationCriterion $row */
    protected function exportRow(Model $row): array
    {
        return [
            $row->supply_type->label(), $row->description, $row->impact->label(), $row->impact->score(), $row->follow_up,
            (int) $row->getAttribute('linkages_count'), $row->status->label(), $row->trashed() ? 'Sí' : 'No',
        ];
    }

    /** Fuente única de verdad: encabezado, filtro y orden de cada columna. */
    protected function columns(): array
    {
        return [
            'supply_type' => ['label' => 'Tipo', 'filter' => 'filterSupplyType', 'type' => 'select', 'options' => SupplyType::options()],
            'description' => ['label' => 'Descripción del bien o servicio', 'width' => 'xl', 'filter' => 'filterDescription', 'hideable' => false],
            'impact' => ['label' => 'Impacto', 'filter' => 'filterImpact', 'type' => 'select', 'options' => ProviderImpact::options()],
            'follow_up' => ['label' => 'Seguimiento y control', 'width' => 'xl', 'filter' => 'filterFollowUp'],
            'providers' => ['label' => 'Proveedores', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Criterios de evaluación</h4>
            <p class="text-muted small mb-0">FO-400-37 · Bienes y servicios que compramos, con el impacto del proveedor y el seguimiento que se le hace.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->criteria" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="provider-evaluation-criteria" :model-class="EvaluationCriterion::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-evaluation-criterion-create" edit-event="open-evaluation-criterion-edit" edit-param="criterionId"
                                     importable :import-errors="$importErrors" import-key-label="Descripción" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->criteria->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->criteria->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->criteria->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->criteria as $criterion)
                    <tr wire:key="criterion-{{ $criterion->id }}" class="{{ $this->rowStatusClass($criterion) }}">
                        <x-table.row-checkbox :id="$criterion->id" :selected="$selected" />
                        <td>{{ $criterion->supply_type->label() }} @if ($criterion->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td>{{ $criterion->description }}</td>
                        <td class="text-nowrap"><span class="badge {{ $criterion->impact->badgeClass() }}">{{ $criterion->impact->label() }} · {{ $criterion->impact->score() }}</span></td>
                        <td>{{ $criterion->follow_up }}</td>
                        <td class="text-center">{{ $criterion->linkages_count ?: '-' }}</td>
                        <td class="text-center"><span class="badge {{ $criterion->status->badgeClass() }}">{{ $criterion->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:administrative::evaluation-criteria.evaluation-criterion-form-modal />
</div>

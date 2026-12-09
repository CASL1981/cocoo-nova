<?php

use App\Enums\Status;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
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
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * Administrativo → Evaluación de proveedores → Criterios de reevaluación: criterios de desempeño del FO-400-38 con su
 * peso y sus tres parámetros. Editables (decisión del 2026-12-04); los activos deben sumar 100 para crear reevaluaciones.
 */
new #[Layout('layouts.app')] #[Title('Criterios de reevaluación')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'reevaluation-criteria.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'reevaluation-criteria.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'reevaluation-criteria.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'reevaluation-criteria.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'reevaluation-criteria.index.sortBy-{authId}')] public string $sortBy = 'sort_order';
    #[Session(key: 'reevaluation-criteria.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    protected function rowModelClass(): string { return ReevaluationCriterion::class; }
    protected function computedRowsProperty(): string { return 'criteria'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', ReevaluationCriterion::class);
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(ReevaluationCriterion::query()->withTrashed());
    }

    #[Computed]
    public function criteria(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Suma de los pesos de los criterios activos (debe ser 100). */
    #[Computed]
    public function activeWeight(): int
    {
        return ReevaluationCriterion::activeWeight();
    }

    #[On('reevaluation-criterion-saved')]
    public function refreshCriteria(): void
    {
        unset($this->criteria, $this->activeWeight);
    }

    /** Los parámetros son tres columnas: no se ordena por ellos. */
    protected function sortableColumns(): array
    {
        return ['sort_order', 'name', 'weight', 'status'];
    }

    protected function exportFileName(): string { return 'criterios-reevaluacion-proveedores'; }

    protected function exportHeadings(): array
    {
        return ['Orden', 'Criterio', 'Qué evalúa', 'Peso', 'Parámetro bajo', 'Escala', 'Parámetro medio', 'Escala', 'Parámetro alto', 'Escala', 'Parámetros intermedios', 'Estado', 'Eliminado'];
    }

    /** @param ReevaluationCriterion $row */
    protected function exportRow(Model $row): array
    {
        $intermediates = collect($row->intermediate_labels ?? [])->map(fn ($label, $value) => "{$value}: {$label}")->implode(' | ');

        return [$row->sort_order, $row->name, $row->description, $row->weight, $row->low_label, $row->low_value, $row->mid_label, $row->mid_value,
            $row->high_label, $row->high_value, $intermediates, $row->status->label(), $row->trashed() ? 'Sí' : 'No'];
    }

    protected function columns(): array
    {
        return [
            'sort_order' => ['label' => 'Orden', 'filter' => null],
            'name' => ['label' => 'Criterio', 'width' => 'xl', 'filter' => 'filterName', 'hideable' => false],
            'weight' => ['label' => 'Peso', 'filter' => null],
            'parameters' => ['label' => 'Parámetros (escala)', 'width' => 'xl', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Criterios de reevaluación</h4>
            <p class="text-muted small mb-0">FO-400-38 · Criterios para la calificación de desempeño de los proveedores de impacto alto.</p>
        </div>

        <div class="card-body">
            <div id="reevaluation-weight-total" @class(['alert d-flex align-items-center gap-2 py-2', 'alert-success' => $this->activeWeight === 100, 'alert-warning' => $this->activeWeight !== 100])>
                <i @class(['bi', 'bi-check-circle' => $this->activeWeight === 100, 'bi-exclamation-triangle' => $this->activeWeight !== 100]) aria-hidden="true"></i>
                <span>
                    Los criterios activos suman <strong>{{ $this->activeWeight }}</strong> de 100.
                    @if ($this->activeWeight !== 100) No se pueden crear reevaluaciones hasta que sumen 100. @endif
                </span>
            </div>

            <x-data-table :paginator="$this->criteria" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="provider-evaluation-criteria" :model-class="ReevaluationCriterion::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-reevaluation-criterion-create" edit-event="open-reevaluation-criterion-edit" edit-param="criterionId" />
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
                    <tr wire:key="reevaluation-criterion-{{ $criterion->id }}" class="{{ $this->rowStatusClass($criterion) }}">
                        <x-table.row-checkbox :id="$criterion->id" :selected="$selected" />
                        <td class="text-center">{{ $criterion->sort_order }} @if ($criterion->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td>
                            {{ $criterion->name }}
                            @if ($criterion->description)<small class="d-block text-body-secondary">{{ $criterion->description }}</small>@endif
                        </td>
                        <td class="text-center fw-semibold">{{ $criterion->weight }}</td>
                        <td class="small">
                            @foreach ($criterion->parameters() as $value => $label)
                                <span class="d-block">{{ $value }} · {{ $label }}</span>
                            @endforeach
                        </td>
                        <td class="text-center"><span class="badge {{ $criterion->status->badgeClass() }}">{{ $criterion->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:administrative::evaluation-criteria.reevaluation-criterion-form-modal />
</div>

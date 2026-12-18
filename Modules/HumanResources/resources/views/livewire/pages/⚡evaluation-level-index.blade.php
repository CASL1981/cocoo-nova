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
use Modules\HumanResources\App\Models\EvaluationLevel;

/**
 * Talento Humano → Niveles de evaluación (ruta evaluation-levels.index): los usuarios definen cómo se interpreta el
 * resultado de las evaluaciones de desempeño (nombre, rango con dos decimales y color). Listado estándar con
 * eliminar, activar/inactivar, restaurar, auditoría y exportación; aviso de los rangos sin nivel (coverageGaps).
 * Permisos evaluation-levels-{read,create,update,delete,toggle,reverse}.
 */
new #[Layout('layouts.app')] #[Title('Niveles de evaluación')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'evaluation-levels.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'evaluation-levels.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'evaluation-levels.index.perPage-{authId}')] public int $perPage = 10;
    #[Session(key: 'evaluation-levels.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'evaluation-levels.index.sortBy-{authId}')] public string $sortBy = 'min_result';
    #[Session(key: 'evaluation-levels.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    protected function rowModelClass(): string { return EvaluationLevel::class; }
    protected function computedRowsProperty(): string { return 'levels'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', EvaluationLevel::class);
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(EvaluationLevel::query()->withTrashed());
    }

    #[Computed]
    public function levels(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /**
     * Rangos de 1.00 a 5.00 sin nivel activo: una evaluación con ese resultado no se puede guardar. Se calcula en
     * cada render (sin caché) para reflejar activar, inactivar, eliminar y restaurar.
     *
     * @return list<string>
     */
    public function gaps(): array
    {
        return EvaluationLevel::coverageGaps();
    }

    #[On('evaluation-level-saved')]
    public function refreshLevels(): void
    {
        unset($this->levels);
    }

    protected function exportFileName(): string { return 'niveles-de-evaluacion'; }

    protected function exportHeadings(): array
    {
        return ['Nombre', 'Desde', 'Hasta', 'Color', 'Estado', 'Eliminado'];
    }

    protected function exportRow(Model $row): array
    {
        if (! $row instanceof EvaluationLevel) {
            return [];
        }

        return [$row->name, $row->min_result, $row->max_result, $row->color->label(), $row->status->label(), $row->trashed() ? 'Sí' : 'No'];
    }

    protected function columns(): array
    {
        return [
            'name' => ['label' => 'Nombre', 'width' => 'lg', 'filter' => 'filterName', 'hideable' => false],
            'min_result' => ['label' => 'Desde', 'filter' => null],
            'max_result' => ['label' => 'Hasta', 'filter' => null],
            'color' => ['label' => 'Se muestra como', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }

    protected function sortableColumns(): array
    {
        return ['name', 'min_result', 'max_result', 'status'];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Niveles de evaluación</h4>
            <p class="text-muted small mb-0">Cómo se interpreta el resultado (1.00 a 5.00) de las evaluaciones de desempeño. Los cambios aplican a las evaluaciones que se registren o editen después.</p>
        </div>

        <div class="card-body">
            @php($gaps = $this->gaps())
            @if ($gaps !== [])
                <div class="alert alert-warning py-2 small" role="alert" id="evaluation-levels-coverage">
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                    Resultados sin nivel activo: <strong>{{ implode(', ', $gaps) }}</strong>. Una evaluación con ese resultado no se podrá guardar.
                </div>
            @endif

            <x-data-table :paginator="$this->levels" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="evaluation-levels" :model-class="EvaluationLevel::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-evaluation-level-create" edit-event="open-evaluation-level-edit" edit-param="levelId" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->levels->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->levels->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->levels->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->levels as $level)
                    <tr wire:key="evaluation-level-{{ $level->id }}" class="{{ $this->rowStatusClass($level) }}">
                        <x-table.row-checkbox :id="$level->id" :selected="$selected" />
                        <td>{{ $level->name }} @if ($level->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td class="text-center">{{ $level->min_result }}</td>
                        <td class="text-center">{{ $level->max_result }}</td>
                        <td class="text-center"><span class="badge {{ $level->color->badgeClass() }}">{{ $level->name }}</span></td>
                        <td class="text-center"><span class="badge {{ $level->status->badgeClass() }}">{{ $level->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Sin niveles: agrega al menos uno para poder registrar evaluaciones.</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:humanresources::evaluation-levels.evaluation-level-form-modal />
</div>

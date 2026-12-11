<?php

use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Enums\SubstitutionScope;
use App\Models\Process;
use App\Models\ProcessSubstitution;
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

/**
 * Reemplazos de directores de proceso: quién aprueba en lugar del director
 * (vacaciones, licencias) o de forma permanente (sin fecha de fin).
 *
 * El alcance (SubstitutionScope) define qué aprueba el reemplazo: `all` = todas las
 * funciones del director (requisiciones, proveedores, órdenes de compra) y
 * `requisitions` = solo revisa requisiciones (filtro ProcessSubstitution::covering()). Un
 * reemplazo cuenta mientras hoy esté entre starts_on y ends_on, ambos inclusive; ends_on
 * vacío = permanente (scope activeOn()). Tabla process_substitutions;
 * permisos process-substitutions-*; crear/editar en el modal que emite `process-substitution-saved`.
 */
new #[Layout('layouts.app')] #[Title('Reemplazos de directores')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions,
        HasColumnFilters, HasColumnVisibility, ExportsRows, Notifies;

    // Filtros, tamaño de página, columnas ocultas y orden recordados por usuario ({authId}).
    // Proceso y alcance se filtran por igualdad, observaciones con LIKE %valor%.
    // Por defecto 10 filas y los reemplazos más recientes primero (starts_on descendente).
    #[Session(key: 'process-substitutions.index.filterProcessId-{authId}')] public string $filterProcessId = '';
    #[Session(key: 'process-substitutions.index.filterScope-{authId}')] public string $filterScope = '';
    #[Session(key: 'process-substitutions.index.filterObservations-{authId}')] public string $filterObservations = '';
    #[Session(key: 'process-substitutions.index.perPage-{authId}')] public int $perPage = 10;
    #[Session(key: 'process-substitutions.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'process-substitutions.index.sortBy-{authId}')] public string $sortBy = 'starts_on';
    #[Session(key: 'process-substitutions.index.sortDirection-{authId}')] public string $sortDirection = 'desc';

    // Modelo y propiedad computada que usan las acciones masivas de HasBulkRowActions.
    protected function rowModelClass(): string { return ProcessSubstitution::class; }
    protected function computedRowsProperty(): string { return 'substitutions'; }

    /** Proceso y Reemplazo se ordenan por su nombre, no por su id (2026-12-10). */
    protected function sortExpressions(): array
    {
        return [
            'process_id' => Process::withTrashed()->select('name')->whereColumn('processes.id', 'process_substitutions.process_id'),
            'substitute_id' => [
                User::query()->select('name')->whereColumn('users.id', 'process_substitutions.substitute_id'),
                User::query()->select('lastname')->whereColumn('users.id', 'process_substitutions.substitute_id'),
            ],
        ];
    }

    /** Exige process-substitutions-read (viewAny). */
    public function mount(): void
    {
        Gate::authorize('viewAny', ProcessSubstitution::class);
    }

    /**
     * Consulta base del listado y la exportación, incluidos los eliminados.
     * Carga el proceso aunque esté eliminado (para no perder su nombre), su director actual
     * y el reemplazo, solo con las columnas que se muestran.
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(
            ProcessSubstitution::query()->withTrashed()
                ->with(['process' => fn ($q) => $q->withTrashed()->select('id', 'name', 'director_id'),
                        'process.director:id,name,lastname', 'substitute:id,name,lastname'])
        );
    }

    /** Página actual: consulta base + orden; tamaño validado (10/25/50/100, si no 10). */
    #[Computed]
    public function substitutions(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Recalcula la página cuando el modal crea o edita un reemplazo. */
    #[On('process-substitution-saved')]
    public function refreshSubstitutions(): void
    {
        unset($this->substitutions);
    }

    protected function exportFileName(): string { return 'reemplazos-directores'; }

    /** Encabezados del Excel/CSV: agrega Director (no es columna del listado) y Eliminado. */
    protected function exportHeadings(): array
    {
        return ['Proceso', 'Director', 'Reemplazo', 'Desde', 'Hasta', 'Alcance', 'Observaciones', 'Creado', 'Eliminado'];
    }

    /**
     * Una fila del Excel/CSV; fechas en Y-m-d y "Permanente" cuando no hay fecha de fin.
     *
     * @param ProcessSubstitution $row
     */
    protected function exportRow(Model $row): array
    {
        return [
            $row->process?->name, $row->process?->director?->fullName(), $row->substitute?->fullName(),
            $row->starts_on->format('Y-m-d'), $row->ends_on?->format('Y-m-d') ?? 'Permanente', $row->scope->label(), $row->observations,
            $row->created_at->format('Y-m-d'), $row->trashed() ? 'Sí' : 'No',
        ];
    }

    /**
     * Fuente única de verdad: encabezado, filtro y orden de cada columna.
     * El filtro de Proceso ofrece solo procesos no eliminados (id => nombre, A→Z).
     */
    protected function columns(): array
    {
        return [
            'process_id' => ['label' => 'Proceso', 'width' => 'md', 'filter' => 'filterProcessId', 'type' => 'select',
                             'options' => Process::query()->orderBy('name')->pluck('name', 'id')->all(), 'hideable' => false],
            'substitute_id' => ['label' => 'Reemplazo', 'width' => 'lg', 'filter' => null],
            'starts_on' => ['label' => 'Desde', 'filter' => null],
            'ends_on' => ['label' => 'Hasta', 'filter' => null],
            'scope' => ['label' => 'Alcance', 'filter' => 'filterScope', 'type' => 'select', 'options' => SubstitutionScope::options()],
            'observations' => ['label' => 'Observaciones', 'width' => 'xl', 'filter' => 'filterObservations'],
            'created_at' => ['label' => 'Creado', 'filter' => null],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header"><h4 class="card-title mb-0">Reemplazos de directores</h4></div>

        <div class="card-body">
            <x-data-table :paginator="$this->substitutions" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="process-substitutions" :model-class="ProcessSubstitution::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-process-substitution-create" edit-event="open-process-substitution-edit"
                                     edit-param="substitutionId" :toggle="false" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->substitutions->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->substitutions->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->substitutions->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->substitutions as $substitution)
                    <tr wire:key="substitution-{{ $substitution->id }}" class="{{ $this->rowStatusClass($substitution) }}">
                        <x-table.row-checkbox :id="$substitution->id" :selected="$selected" />
                        <td>{{ $substitution->process?->name ?? '-' }} @if ($substitution->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td>{{ $substitution->substitute?->fullName() ?? '-' }}</td>
                        <td>{{ $substitution->starts_on->format('Y/m/d') }}</td>
                        <td>
                            @if ($substitution->isPermanent())
                                <span class="badge bg-info">Permanente</span>
                            @else
                                {{ $substitution->ends_on->format('Y/m/d') }}
                            @endif
                        </td>
                        <td><span class="badge {{ $substitution->scope->badgeClass() }}">{{ $substitution->scope->label() }}</span></td>
                        <td>{{ $substitution->observations ?? '-' }}</td>
                        <td>{{ $substitution->created_at->format('Y/m/d') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:processes.process-substitution-form-modal />
</div>

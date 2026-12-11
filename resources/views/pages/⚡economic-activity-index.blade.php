<?php

use App\Contracts\RowImporter;
use App\Enums\Status;
use App\Imports\EconomicActivityImporter;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
use App\Models\EconomicActivity;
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
 * Configuración → Actividades económicas: catálogo CIIU Rev. 4 A.C. que usa el FO-300-01.
 *
 * Listado estándar (tabla economic_activities) con filtros por columna, orden, selección,
 * acciones masivas (eliminar, activar/inactivar, restaurar), importación y exportación.
 * Crear/editar vive en el modal de clase que emite `economic-activity-saved`. Permisos:
 * economic-activities-{read,create,update,delete,toggle,reverse,import}; una actividad
 * usada por un FO-300-01 no se elimina (EconomicActivityPolicy).
 */
new #[Layout('layouts.app')] #[Title('Actividades económicas (CIIU)')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, ImportsRows, Notifies;

    // Filtros, tamaño de página, columnas ocultas y orden se recuerdan en la sesión por usuario
    // ({authId}). Filtro vacío = no filtra; texto = LIKE %valor%, Estado = igualdad exacta.
    // Por defecto: 10 filas por página, orden por código ascendente.
    #[Session(key: 'economic-activities.index.filterCode-{authId}')] public string $filterCode = '';
    #[Session(key: 'economic-activities.index.filterDescription-{authId}')] public string $filterDescription = '';
    #[Session(key: 'economic-activities.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'economic-activities.index.perPage-{authId}')] public int $perPage = 10;
    #[Session(key: 'economic-activities.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'economic-activities.index.sortBy-{authId}')] public string $sortBy = 'code';
    #[Session(key: 'economic-activities.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    // Modelo y propiedad computada que usan las acciones masivas de HasBulkRowActions.
    protected function rowModelClass(): string { return EconomicActivity::class; }
    protected function computedRowsProperty(): string { return 'activities'; }

    /** Exige economic-activities-read (viewAny). */
    public function mount(): void
    {
        Gate::authorize('viewAny', EconomicActivity::class);
    }

    /** Consulta base del listado y la exportación, incluidas las eliminadas. */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(EconomicActivity::query()->withTrashed());
    }

    /** Página actual: consulta base + orden elegido; tamaño validado (10/25/50/100, si no 10). */
    #[Computed]
    public function activities(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Recalcula la página cuando el modal crea o edita una actividad. */
    #[On('economic-activity-saved')]
    public function refreshActivities(): void
    {
        unset($this->activities);
    }

    /** Importador Excel/CSV: clave `code`, completa ceros a la izquierda del código. */
    protected function importer(): RowImporter
    {
        return new EconomicActivityImporter;
    }

    /** Tras importar: limpia la selección y recarga la página. */
    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->activities);
    }

    protected function exportFileName(): string { return 'actividades-economicas-ciiu'; }

    protected function exportHeadings(): array
    {
        return ['Código', 'Descripción', 'Estado', 'Eliminado'];
    }

    /** @param EconomicActivity $row */
    protected function exportRow(Model $row): array
    {
        return [$row->code, $row->description, $row->status->label(), $row->trashed() ? 'Sí' : 'No'];
    }

    /**
     * Fuente única de verdad: encabezado, filtro y orden de cada columna.
     * La descripción es larga (ancho xl, recortada con tooltip) y no se puede ocultar.
     */
    protected function columns(): array
    {
        return [
            'code' => ['label' => 'Código', 'filter' => 'filterCode'],
            'description' => ['label' => 'Descripción', 'width' => 'xl', 'filter' => 'filterDescription', 'hideable' => false],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Actividades económicas (CIIU)</h4>
            <p class="text-muted small mb-0">Clasificación CIIU Rev. 4 adaptada para Colombia (DIAN) que ofrece el formulario FO-300-01.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->activities" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="economic-activities" :model-class="EconomicActivity::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-economic-activity-create" edit-event="open-economic-activity-edit" edit-param="activityId"
                                     importable :import-errors="$importErrors" import-key-label="Código" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->activities->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->activities->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->activities->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->activities as $activity)
                    <tr wire:key="economic-activity-{{ $activity->id }}" class="{{ $this->rowStatusClass($activity) }}">
                        <x-table.row-checkbox :id="$activity->id" :selected="$selected" />
                        <td class="text-center" style="width: 15%;">{{ $activity->code }} @if ($activity->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td style="width: 70%;">{{ $activity->description }}</td>
                        <td class="text-center" style="width: 15%;"><span class="badge {{ $activity->status->badgeClass() }}">{{ $activity->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:economic-activities.economic-activity-form-modal />
</div>

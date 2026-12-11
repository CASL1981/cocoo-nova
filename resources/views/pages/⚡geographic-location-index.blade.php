<?php

use App\Contracts\RowImporter;
use App\Enums\GeographicLevel;
use App\Enums\Status;
use App\Imports\GeographicLocationImporter;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
use App\Models\GeographicLocation;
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
 * Configuración → Ubicación geográfica: países, departamentos y ciudades en una sola tabla.
 *
 * Tabla jerárquica geographic_locations (país → departamento → ciudad por parent_id).
 * Listado estándar con filtros, orden, acciones masivas, importación y exportación;
 * crear/editar en el modal de clase que emite `geographic-location-saved`. Permisos
 * geographic-locations-*; las reglas de bloqueo (en uso, con hijas, padre eliminado)
 * viven en GeographicLocationPolicy y SaveGeographicLocation.
 */
new #[Layout('layouts.app')] #[Title('Ubicación geográfica')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        ExportsRows, ImportsRows, Notifies;
    // Se renombra el método del trait para envolverlo: el filtro "Pertenece a" no es una
    // columna real y se aplica aparte en applyColumnFilters() de esta página.
    use HasColumnFilters {
        applyColumnFilters as applyStandardColumnFilters;
    }

    // Filtros, tamaño de página, columnas ocultas y orden recordados por usuario ({authId}).
    // Vacío = no filtra; Nivel y Estado por igualdad, el resto con LIKE %valor%.
    // Por defecto: 10 filas, orden alfabético por nombre ascendente.
    #[Session(key: 'geographic-locations.index.filterLevel-{authId}')] public string $filterLevel = '';
    #[Session(key: 'geographic-locations.index.filterCode-{authId}')] public string $filterCode = '';
    #[Session(key: 'geographic-locations.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'geographic-locations.index.filterParent-{authId}')] public string $filterParent = '';
    #[Session(key: 'geographic-locations.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'geographic-locations.index.perPage-{authId}')] public int $perPage = 10;
    #[Session(key: 'geographic-locations.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'geographic-locations.index.sortBy-{authId}')] public string $sortBy = 'name';
    #[Session(key: 'geographic-locations.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    // Modelo y propiedad computada que usan las acciones masivas de HasBulkRowActions.
    protected function rowModelClass(): string { return GeographicLocation::class; }
    protected function computedRowsProperty(): string { return 'locations'; }

    /** Exige geographic-locations-read (viewAny). */
    public function mount(): void
    {
        Gate::authorize('viewAny', GeographicLocation::class);
    }

    /**
     * Consulta base del listado y la exportación, incluidas las eliminadas.
     * "Pertenece a" busca en el nombre del padre y del abuelo (ej. "Colombia" trae sus ciudades).
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(GeographicLocation::query()->withTrashed()->with('parent.parent'));
    }

    /**
     * Aplica los filtros estándar y luego "Pertenece a".
     *
     * Vacía filterParent un momento para que el trait no intente filtrar una columna
     * `parent` inexistente y lo restaura enseguida. Luego busca el texto en el nombre del
     * padre o del abuelo, incluidos eliminados. Ej.: "Colombia" trae sus departamentos
     * (padre = Colombia) y sus ciudades (abuelo = Colombia).
     *
     * @param  Builder<GeographicLocation>  $query
     * @return Builder<GeographicLocation>
     */
    protected function applyColumnFilters(Builder $query): Builder
    {
        $parent = $this->filterParent;
        $this->filterParent = '';
        $query = $this->applyStandardColumnFilters($query);
        $this->filterParent = $parent;

        if ($parent !== '') {
            $query->whereHas('parent', fn (Builder $inner) => $inner->withTrashed()
                ->where(fn (Builder $names) => $names->where('name', 'like', "%{$parent}%")
                    ->orWhereHas('parent', fn (Builder $grand) => $grand->withTrashed()->where('name', 'like', "%{$parent}%"))));
        }

        return $query;
    }

    /**
     * Orden del listado (reemplaza el de HasSortableColumns).
     *
     * Columna real: ordena por ella (una no permitida cae a `name`) y desempata por id
     * para que la paginación sea estable. "Pertenece a": subconsulta con el nombre del
     * padre (incluidos eliminados) y desempate por nombre; los países, sin padre, quedan
     * con valor nulo (primero en ascendente en MySQL/SQLite).
     */
    protected function applySort(Builder $query): Builder
    {
        if ($this->sortBy !== 'parent') {
            $columns = $this->sortableColumns();
            $column = in_array($this->sortBy, $columns, true) ? $this->sortBy : 'name';

            return $query->orderBy($column, $this->sortDirection === 'desc' ? 'desc' : 'asc')->orderBy('id');
        }

        return $query->orderBy(
            GeographicLocation::withTrashed()->select('name')->from('geographic_locations as parents')
                ->whereColumn('parents.id', 'geographic_locations.parent_id'),
            $this->sortDirection === 'desc' ? 'desc' : 'asc'
        )->orderBy('name');
    }

    /** Página actual: consulta base + orden; tamaño validado (10/25/50/100, si no 10). */
    #[Computed]
    public function locations(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Recalcula la página cuando el modal crea o edita una ubicación. */
    #[On('geographic-location-saved')]
    public function refreshLocations(): void
    {
        unset($this->locations);
    }

    /** Importador: clave `code`, padre por `parent_code`; celda vacía conserva el valor. */
    protected function importer(): RowImporter
    {
        return new GeographicLocationImporter;
    }

    /** Tras importar: limpia la selección y recarga la página. */
    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->locations);
    }

    protected function exportFileName(): string { return 'ubicacion-geografica'; }

    protected function exportHeadings(): array
    {
        return ['Nivel', 'Código', 'Nombre', 'Código del padre', 'Pertenece a', 'Población', 'Estado', 'Eliminado'];
    }

    /**
     * Una fila del Excel/CSV. "Pertenece a" es la ruta completa del padre (parentPath()).
     *
     * @param GeographicLocation $row
     */
    protected function exportRow(Model $row): array
    {
        return [
            $row->level->label(), $row->code, $row->name, $row->parent?->code, $row->parentPath(),
            $row->population, $row->status->label(), $row->trashed() ? 'Sí' : 'No',
        ];
    }

    /**
     * Fuente única de verdad: encabezado, filtro y orden de cada columna.
     * `parent` no existe en la tabla: su filtro y orden los resuelve esta página.
     * Población no tiene filtro (null) pero sí se ordena.
     */
    protected function columns(): array
    {
        return [
            'level' => ['label' => 'Nivel', 'filter' => 'filterLevel', 'type' => 'select', 'options' => GeographicLevel::options()],
            'code' => ['label' => 'Código', 'filter' => 'filterCode'],
            'name' => ['label' => 'Nombre', 'width' => 'lg', 'filter' => 'filterName', 'hideable' => false],
            'parent' => ['label' => 'Pertenece a', 'width' => 'lg', 'filter' => 'filterParent'],
            'population' => ['label' => 'Población', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Ubicación geográfica</h4>
            <p class="text-muted small mb-0">Países, departamentos y ciudades que usan los formularios de la aplicación.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->locations" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="geographic-locations" :model-class="GeographicLocation::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-geographic-location-create" edit-event="open-geographic-location-edit" edit-param="locationId"
                                     importable :import-errors="$importErrors" import-key-label="Código" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->locations->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->locations->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->locations->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->locations as $location)
                    <tr wire:key="geographic-location-{{ $location->id }}" class="{{ $this->rowStatusClass($location) }}">
                        <x-table.row-checkbox :id="$location->id" :selected="$selected" />
                        <td><span class="badge {{ $location->level->badgeClass() }}">{{ $location->level->label() }}</span></td>
                        <td>{{ $location->code }} @if ($location->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td>{{ $location->name }}</td>
                        <td>{{ $location->parentPath() ?: '-' }}</td>
                        <td class="text-end">{{ $location->population !== null ? number_format($location->population, 0, ',', '.') : '-' }}</td>
                        <td><span class="badge {{ $location->status->badgeClass() }}">{{ $location->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:geographic-locations.geographic-location-form-modal />
</div>

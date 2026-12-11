<?php

use App\Livewire\Concerns\DuplicatesRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Models\ServicePoint;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use App\Exports\GenericExport;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Listado de sedes/servicios. Mismo esqueleto que role-index/user-index:
 * paginación, orden por columna y filtros persistidos en sesión por usuario.
 *
 * Tabla service_points: cada sede es un centro de costos (C.C./C.U.); la de código '1'
 * es la Oficina Principal (ServicePoint::HEADQUARTERS_CODE), que abarca todas en Farmacia.
 * Permisos service-points-*; crear/editar en el modal que emite `service-point-saved`.
 * Pantalla anterior a la interfaz estándar: búsqueda única y no muestra eliminadas.
 */
new #[Layout('layouts.app')] #[Title('Sedes y Servicios')] class extends Component
{
    use WithPagination, DuplicatesRows, HasAuthScopedSession, HasSortableColumns, Notifies;

    // Modelo y propiedad computada que usa DuplicatesRows.
    protected function rowModelClass(): string { return ServicePoint::class; }
    protected function computedRowsProperty(): string { return 'servicePoints'; }

    /**
     * Duplica la sede de la fila (sin selección por checkbox en este listado).
     * Autoriza `duplicate` (= service-points-create); la copia lleva código y abreviatura
     * con sufijo -COPIA (-COPIA-2, …) y nace Inactiva (ServicePoint::prepareDuplicate()).
     */
    public function duplicate(int $id): void
    {
        $this->duplicateRecord($id);
    }

    // Tamaños de página permitidos; cualquier otro valor usa 10.
    private const PER_PAGE = [10, 25, 50, 100];

    // Preferencias recordadas en la sesión de cada usuario ({authId}).
    #[Session(key: 'service-points.index.perPage-{authId}')]
    public int $perPage = 10;

    // Búsqueda única: código, nombre o abreviatura con LIKE %valor% (scope search()).
    #[Session(key: 'service-points.index.filterName-{authId}')]
    public string $filterName = '';

    // Orden por defecto: código ascendente, como número (ej. 1, 2, 10, 1000; ver sortExpressions()).
    #[Session(key: 'service-points.index.sortBy-{authId}')]
    public string $sortBy = 'code';

    #[Session(key: 'service-points.index.sortDirection-{authId}')]
    public string $sortDirection = 'asc';

    /** Exige service-points-read (viewAny). */
    public function mount(): void
    {
        Gate::authorize('viewAny', ServicePoint::class);
    }

    /** Al cambiar el tamaño de página o un filtro, vuelve a la página 1. */
    public function updated(string $property): void
    {
        if ($property === 'perPage' || str_starts_with($property, 'filter')) {
            $this->resetPage();
        }
    }

    /** Limpia la búsqueda y vuelve a la página 1. */
    public function resetFilters(): void
    {
        $this->reset(['filterName']);
        $this->resetPage();
    }

    /**
     * El código es texto (string(20)) pero hoy todos son números de distinto largo (1, 1000, 1100…): ordenado
     * como texto quedaría '1', '10', '2'. Se ordena primero por largo y luego por el texto, que para números
     * equivale al orden numérico y no falla si mañana aparece un código con letras (2026-12-10).
     */
    protected function sortExpressions(): array
    {
        return ['code' => [DB::raw('LENGTH(code)'), 'code']];
    }

    /** Columnas por las que HasSortableColumns acepta ordenar (lista blanca). */
    protected function sortableColumns(): array
    {
        return ['id', 'code', 'name', 'abbreviation', 'type', 'status', 'created_at'];
    }

    /** Página actual: búsqueda + orden; la misma consulta que usa export(). */
    #[Computed]
    public function servicePoints(): LengthAwarePaginator
    {
        $perPage = in_array($this->perPage, self::PER_PAGE, true) ? $this->perPage : 10;

        $query = ServicePoint::query()->search($this->filterName);

        return $this->applySort($query)->paginate($perPage);
    }

    /** Recalcula la página cuando el modal crea o edita una sede. */
    #[On('service-point-saved')]
    public function refreshServicePoints(): void
    {
        unset($this->servicePoints);
    }

    /**
     * Elimina una sede (service-points-delete). Una sede en uso no se elimina y se informa el motivo
     * (ServicePoint::usageReason(): usuarios, pendientes, requisiciones, órdenes, Oficina Principal).
     */
    public function delete(int $id): void
    {
        $servicePoint = ServicePoint::findOrFail($id);

        if (($reason = $servicePoint->usageReason()) !== null) {
            $this->toastError($reason);

            return;
        }

        Gate::authorize('delete', $servicePoint);

        $servicePoint->delete();
        $this->toastSuccess('Centro de costos eliminado correctamente');
    }

    /**
     * Exporta el listado respetando el filtro y el orden actuales de la tabla.
     * $format: 'xlsx' o 'csv' (lista blanca, como ExportsRows; otro valor → 404). Maatwebsite\Excel infiere el
     * escritor por la extensión. Nombre: sedes-servicios-AAAA-MM-DD_HHMMSS.
     */
    public function export(string $format)
    {
        Gate::authorize('viewAny', ServicePoint::class); // mismo permiso que ver el listado
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        $query = $this->applySort(ServicePoint::query()->search($this->filterName));

        $export = new GenericExport(
            query: $query,
            headings: ['Código', 'Nombre', 'Abreviatura', 'Tipo', 'Estado', 'Creado'],
            mapRow: fn (ServicePoint $sp) => [
                $sp->code,
                $sp->name,
                $sp->abbreviation,
                $sp->type->label(),
                $sp->status->label(),
                $sp->created_at->format('Y-m-d'),
            ],
        );

        return Excel::download($export, 'sedes-servicios-'.now()->format('Y-m-d_His').'.'.$format);
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h4 class="card-title mb-0">Sedes y Servicios</h4>
            @can('create', ServicePoint::class)
                <button type="button" wire:click="$dispatch('open-service-point-create')" class="btn btn-primary btn-sm">
                    Agregar
                </button>
            @endcan
        </div>

        <div class="card-body">
            <div class="row mb-3 align-items-center g-2">
                <div class="col-md-3">
                    <label class="d-inline-flex align-items-center gap-2">Mostrar
                        <select wire:model.live="perPage" class="form-select form-select-sm w-auto">
                            @foreach ([10, 25, 50, 100] as $size)
                                <option value="{{ $size }}">{{ $size }}</option>
                            @endforeach
                        </select>
                        registros
                    </label>
                </div>
                <div class="col-md-6">
                    <input type="search" wire:model.live.debounce.300ms="filterName"
                           class="form-control form-control-sm" placeholder="Buscar por código, nombre o abreviatura...">
                </div>
                <div class="col-md-3 text-md-end">
                    <button type="button" wire:click="export('xlsx')" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-file-earmark-excel"></i> Excel
                    </button>
                    <button type="button" wire:click="export('csv')" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-filetype-csv"></i> CSV
                    </button>
                    <button wire:click="resetFilters" type="button" class="btn btn-sm btn-outline-secondary">
                        Limpiar filtros
                    </button>
                </div>
            </div>

            <div class="table-responsive table-scroll-10 border rounded" wire:loading.class="opacity-50">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            @foreach (['code' => 'Código', 'name' => 'Nombre', 'abbreviation' => 'Abreviatura', 'type' => 'Tipo', 'status' => 'Estado', 'created_at' => 'Creado'] as $col => $label)
                                <th role="button" wire:click="sort('{{ $col }}')">
                                    {{ $label }}
                                    @if ($sortBy === $col) {{ $sortDirection === 'asc' ? '▲' : '▼' }} @endif
                                </th>
                            @endforeach
                            <th class="text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->servicePoints as $sp)
                            <tr wire:key="sp-{{ $sp->id }}">
                                <td>{{ $sp->code }}</td>
                                <td>{{ $sp->name }}</td>
                                <td>{{ $sp->abbreviation }}</td>
                                <td>{{ $sp->type->label() }}</td>
                                <td><span class="badge {{ $sp->status->badgeClass() }}">{{ $sp->status->label() }}</span></td>
                                <td>{{ $sp->created_at->format('Y/m/d') }}</td>
                                <td class="text-center">
                                    @can('update', $sp)
                                        <button type="button" wire:click="$dispatch('open-service-point-edit', { servicePointId: {{ $sp->id }} })"
                                                class="btn btn-sm btn-outline-primary">Editar</button>
                                    @endcan
                                    @can('duplicate', $sp)
                                        <button type="button" wire:click="duplicate({{ $sp->id }})" wire:loading.attr="disabled"
                                                class="btn btn-sm btn-outline-primary" title="Duplicar" aria-label="Duplicar"><i class="bi bi-copy"></i></button>
                                    @endcan
                                    @can('delete', $sp)
                                        <button type="button"
                                                x-on:click="confirmAction({ title: 'Eliminar sede/servicio', text: '¿Eliminar {{ addslashes($sp->name) }}?' }).then(() => $wire.delete({{ $sp->id }})).catch(() => {})"
                                                class="btn btn-sm btn-danger">Eliminar</button>
                                    @endcan
                                    <button type="button"
                                            wire:click="$dispatch('open-userstamps-audit', { modelClass: 'App\\Models\\ServicePoint', modelId: {{ $sp->id }} })"
                                            class="btn btn-sm btn-outline-info" title="Auditoría">
                                        <i class="bi bi-clock-history"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Sin resultados</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-table.pagination :paginator="$this->servicePoints" />
        </div>
    </div>

    <livewire:service-points.service-point-form-modal />
</div>

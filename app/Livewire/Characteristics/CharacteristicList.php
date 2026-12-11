<?php

namespace App\Livewire\Characteristics;

use App\Enums\Status;
use App\Livewire\Concerns\DuplicatesRows;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Models\Characteristic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Panel izquierdo de /characteristics: lista de Characteristic con la interfaz estándar de listados.
 * Al hacer clic en una fila, avisa al panel derecho (CharacteristicOptionList) y al modal de opciones
 * cuál característica está activa, vía evento 'characteristic-selected'.
 *
 * Emite: 'characteristic-selected' con el parámetro characteristicId (lo escuchan
 * CharacteristicOptionList::setCharacteristic y CharacteristicOptionFormModal::rememberCharacteristic).
 * Escucha: 'characteristic-saved' (sin parámetros, de CharacteristicFormModal) para refrescar.
 * Filtros, orden, tamaño de página y columnas ocultas se guardan en sesión por usuario.
 * Permisos: línea characteristics (read para ver; el resto lo decide CharacteristicPolicy).
 */
class CharacteristicList extends Component
{
    use DuplicatesRows, ExportsRows, HasAuthScopedSession, HasBulkRowActions, HasColumnFilters, HasColumnVisibility,
        HasSortableColumns, Notifies, WithPagination;

    #[Session(key: 'characteristics.list.filterName-{authId}')]
    public string $filterName = '';

    #[Session(key: 'characteristics.list.filterCode-{authId}')]
    public string $filterCode = '';

    #[Session(key: 'characteristics.list.filterStatus-{authId}')]
    public string $filterStatus = '';

    #[Session(key: 'characteristics.list.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'characteristics.list.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'characteristics.list.sortBy-{authId}')]
    public string $sortBy = 'name';

    #[Session(key: 'characteristics.list.sortDirection-{authId}')]
    public string $sortDirection = 'asc';

    // Característica cuyas opciones se ven a la derecha (resaltada en la tabla).
    public ?int $activeCharacteristicId = null;

    /** 403 sin characteristics-read. */
    public function mount(): void
    {
        Gate::authorize('viewAny', Characteristic::class);
    }

    /** Modelo de las acciones masivas, duplicar y exportar. */
    protected function rowModelClass(): string
    {
        return Characteristic::class;
    }

    /** Nombre del #[Computed] del paginador que se refresca tras cada acción. */
    protected function computedRowsProperty(): string
    {
        return 'characteristics';
    }

    /** El usuario hace clic en una fila: avisa al panel de opciones y resalta la fila activa. */
    public function selectCharacteristic(int $id): void
    {
        $this->activeCharacteristicId = $id;
        $this->dispatch('characteristic-selected', characteristicId: $id);
    }

    /**
     * Al marcar exactamente una característica, la activa también en el panel de opciones,
     * para que el usuario no tenga que hacer clic adicional sobre la fila.
     * Hook updated{Propiedad}: corre después de updatedHasRowSelection().
     */
    public function updatedSelected(): void
    {
        if (count($this->selected) === 1) {
            $this->selectCharacteristic((int) $this->selected[0]);
        }
    }

    /**
     * Consulta base compartida por el listado y la exportación.
     * Incluye eliminadas para mostrarlas resaltadas y permitir restaurarlas.
     *
     * @return Builder<Characteristic>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Characteristic::query()->withTrashed());
    }

    /**
     * Página actual del listado (filtros + orden + tamaño de página validado).
     *
     * @return LengthAwarePaginator<int, Characteristic>
     */
    #[Computed]
    public function characteristics(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Tras guardar en el modal, vuelve a consultar la página. */
    #[On('characteristic-saved')]
    public function refresh(): void
    {
        unset($this->characteristics);
    }

    /** Archivo: caracteristicas-{fecha_hora}.xlsx|csv. */
    protected function exportFileName(): string
    {
        return 'caracteristicas';
    }

    protected function exportHeadings(): array
    {
        return ['Nombre', 'Código', 'Estado', 'Eliminado', 'Creado'];
    }

    /** @return list<mixed> */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof Characteristic) {
            return [];
        }

        return [$row->name, $row->code, $row->status->label(), $row->trashed() ? 'Sí' : 'No', $row->created_at?->format('Y-m-d')];
    }

    /**
     * Columnas de la tabla: definen filtros, orden y visibilidad (Nombre no se puede ocultar).
     * Nombre y código filtran por coincidencia parcial; estado por valor exacto.
     */
    protected function columns(): array
    {
        return [
            'name' => ['label' => 'Nombre', 'width' => 'md', 'filter' => 'filterName', 'hideable' => false],
            'code' => ['label' => 'Código', 'filter' => 'filterCode'],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }

    public function render(): View
    {
        return view('livewire.characteristics.characteristic-list');
    }
}

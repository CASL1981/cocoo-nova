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
use App\Models\CharacteristicOption;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Panel derecho de /characteristics: opciones de la Characteristic activa, con la interfaz estándar.
 * $characteristicId llega por el evento 'characteristic-selected' que dispara CharacteristicList:
 * no tiene ruta propia, vive siempre dentro del contexto de una característica seleccionada.
 *
 * Escucha: 'characteristic-selected' (parámetro characteristicId) y 'characteristic-option-saved'
 * (sin parámetros, de CharacteristicOptionFormModal). No emite eventos propios.
 * Si la característica está eliminada, la vista bloquea la gestión de sus opciones (parentTrashed)
 * y la Policy lo vuelve a exigir en el servidor.
 */
class CharacteristicOptionList extends Component
{
    use DuplicatesRows, ExportsRows, HasAuthScopedSession, HasBulkRowActions, HasColumnFilters, HasColumnVisibility,
        HasSortableColumns, Notifies, WithPagination;

    // Característica cuyas opciones se muestran; solo la asigna el servidor vía evento.
    #[Locked]
    public ?int $characteristicId = null;

    #[Session(key: 'characteristics.options.filterName-{authId}')]
    public string $filterName = '';

    #[Session(key: 'characteristics.options.filterStatus-{authId}')]
    public string $filterStatus = '';

    #[Session(key: 'characteristics.options.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'characteristics.options.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'characteristics.options.sortBy-{authId}')]
    public string $sortBy = 'name';

    #[Session(key: 'characteristics.options.sortDirection-{authId}')]
    public string $sortDirection = 'asc';

    /** 403 sin characteristics-read. Empieza sin característica: la tabla aparece al elegir una. */
    public function mount(): void
    {
        Gate::authorize('viewAny', CharacteristicOption::class);
    }

    protected function rowModelClass(): string
    {
        return CharacteristicOption::class;
    }

    protected function computedRowsProperty(): string
    {
        return 'options';
    }

    /**
     * Cambia la característica mostrada: olvida la cacheada y limpia filtros, página y selección
     * (resetFilters() hace las tres cosas).
     */
    #[On('characteristic-selected')]
    public function setCharacteristic(int $characteristicId): void
    {
        $this->characteristicId = $characteristicId;
        unset($this->characteristic);
        // Los filtros pertenecen a la característica anterior: se limpian al cambiar.
        $this->resetFilters();
    }

    /** Característica activa (incluida si está eliminada, para avisarlo). */
    #[Computed]
    public function characteristic(): ?Characteristic
    {
        return $this->characteristicId === null ? null : Characteristic::withTrashed()->find($this->characteristicId);
    }

    /** La característica activa está eliminada: sus opciones no se gestionan hasta restaurarla. */
    #[Computed]
    public function parentTrashed(): bool
    {
        return (bool) $this->characteristic()?->trashed();
    }

    /**
     * Opciones de la característica activa, incluidas las eliminadas, con los filtros de columna.
     *
     * @return Builder<CharacteristicOption>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(CharacteristicOption::query()->withTrashed()
            ->where('characteristic_id', $this->characteristicId));
    }

    /**
     * Página actual de opciones; null mientras no se haya elegido característica.
     *
     * @return LengthAwarePaginator<int, CharacteristicOption>|null
     */
    #[Computed]
    public function options(): ?LengthAwarePaginator
    {
        if ($this->characteristicId === null) {
            return null;
        }

        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Tras guardar en el modal, vuelve a consultar la página. */
    #[On('characteristic-option-saved')]
    public function refresh(): void
    {
        unset($this->options);
    }

    /** El código de la característica identifica el archivo descargado (ej. opciones-vat_rates-2026-12-10_153045.xlsx). */
    protected function exportFileName(): string
    {
        return 'opciones-'.($this->characteristic()->code ?? 'caracteristica');
    }

    protected function exportHeadings(): array
    {
        return ['Detalle', 'Estado', 'Eliminado', 'Creado'];
    }

    /** @return list<mixed> */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof CharacteristicOption) {
            return [];
        }

        return [$row->name, $row->status->label(), $row->trashed() ? 'Sí' : 'No', $row->created_at?->format('Y-m-d')];
    }

    /** Columnas: Detalle (no se oculta, filtro parcial) y Estado (filtro exacto). */
    protected function columns(): array
    {
        return [
            'name' => ['label' => 'Detalle', 'width' => 'lg', 'filter' => 'filterName', 'hideable' => false],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }

    public function render(): View
    {
        return view('livewire.characteristics.characteristic-option-list');
    }
}

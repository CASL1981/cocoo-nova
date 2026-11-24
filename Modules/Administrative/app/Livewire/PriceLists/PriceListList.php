<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\PriceLists;

use App\Enums\Status;
use App\Livewire\Concerns\DuplicatesRows;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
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
use Modules\Administrative\App\Actions\DuplicatePriceList;
use Modules\Administrative\App\Models\PriceList;

/**
 * Panel izquierdo de Administrativo → Listas de precios: encabezados de las listas. Al elegir una
 * avisa al panel de precios (PriceListItemList) con el evento 'price-list-selected'.
 */
final class PriceListList extends Component
{
    use DuplicatesRows, ExportsRows, HasAuthScopedSession, HasColumnFilters, HasColumnVisibility,
        HasSortableColumns, Notifies, WithPagination;
    use HasBulkRowActions {
        toggleSelected as private toggleRows;
        deleteSelected as private deleteRows;
        restoreSelected as private restoreRows;
    }

    /** Activar o inactivar cambia si los precios se pueden modificar: se avisa al panel de precios. */
    public function toggleSelected(): void
    {
        $this->toggleRows();
        $this->dispatch('price-list-changed');
    }

    public function deleteSelected(): void
    {
        $this->deleteRows();
        $this->dispatch('price-list-changed');
    }

    public function restoreSelected(): void
    {
        $this->restoreRows();
        $this->dispatch('price-list-changed');
    }

    #[Session(key: 'price-lists.list.filterName-{authId}')]
    public string $filterName = '';

    #[Session(key: 'price-lists.list.filterProvider-{authId}')]
    public string $filterProvider = '';

    #[Session(key: 'price-lists.list.filterStatus-{authId}')]
    public string $filterStatus = '';

    #[Session(key: 'price-lists.list.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'price-lists.list.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'price-lists.list.sortBy-{authId}')]
    public string $sortBy = 'valid_from';

    #[Session(key: 'price-lists.list.sortDirection-{authId}')]
    public string $sortDirection = 'desc';

    // Lista cuyos precios se ven a la derecha (resaltada en la tabla).
    public ?int $activePriceListId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', PriceList::class);
    }

    protected function rowModelClass(): string
    {
        return PriceList::class;
    }

    protected function computedRowsProperty(): string
    {
        return 'lists';
    }

    /** El usuario elige una fila: avisa al panel de precios y la resalta. */
    public function selectPriceList(int $id): void
    {
        $this->activePriceListId = $id;
        $this->dispatch('price-list-selected', priceListId: $id);
    }

    /** Al marcar exactamente una lista también se abre en el panel de precios. */
    public function updatedSelected(): void
    {
        if (count($this->selected) === 1) {
            $this->selectPriceList((int) $this->selected[0]);
        }
    }

    /**
     * Duplicar copia la lista CON sus precios (DuplicatePriceList), no solo el encabezado.
     */
    protected function duplicateRecord(int $id): ?Model
    {
        $source = PriceList::query()->find($id);

        if ($source === null) {
            $this->toastError('Las listas eliminadas no se pueden duplicar.');

            return null;
        }

        Gate::authorize('create', PriceList::class);

        $copy = app(DuplicatePriceList::class)->execute($source);
        unset($this->lists);
        $this->selectPriceList($copy->id);
        $this->toastSuccess("Lista \"{$copy->name}\" creada con sus precios. Quedó inactiva: ajusta nombre, vigencia y precios, y actívala.");

        return $copy;
    }

    /** @return Builder<PriceList> */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(PriceList::query()->withTrashed()->with('provider:id,name,identification')->withCount('items'));
    }

    /** @return LengthAwarePaginator<int, PriceList> */
    #[Computed]
    public function lists(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    #[On('price-list-saved')]
    public function refreshLists(?int $priceListId = null): void
    {
        unset($this->lists);
        $this->dispatch('price-list-changed');

        if ($priceListId !== null) {
            $this->selectPriceList($priceListId);
        }
    }

    #[On('price-list-item-saved')]
    public function refreshCounts(): void
    {
        unset($this->lists);
    }

    /**
     * Filtro de la columna Proveedor: nombre o NIT.
     *
     * @param  Builder<PriceList>  $query
     */
    public function filterByProvider(Builder $query, string $value): void
    {
        $query->whereHas('provider', fn (Builder $provider) => $provider
            ->where(fn (Builder $inner) => $inner->where('name', 'like', "%{$value}%")->orWhere('identification', 'like', "{$value}%")));
    }

    protected function sortableColumns(): array
    {
        return ['name', 'valid_from', 'status'];
    }

    protected function exportFileName(): string
    {
        return 'listas-de-precios';
    }

    protected function exportHeadings(): array
    {
        return ['Lista', 'Proveedor', 'NIT', 'Vigente desde', 'Vigente hasta', 'Precios', 'Estado', 'Eliminada'];
    }

    /** @param PriceList $row */
    protected function exportRow(Model $row): array
    {
        return [
            $row->name, $row->provider?->name, $row->provider?->identification, $row->valid_from->format('d/m/Y'),
            $row->valid_to?->format('d/m/Y'), $row->getAttribute('items_count'), $row->status->label(), $row->trashed() ? 'Sí' : 'No',
        ];
    }

    protected function columns(): array
    {
        return [
            'name' => ['label' => 'Lista', 'width' => 'sm', 'filter' => 'filterName', 'hideable' => false],
            'provider' => ['label' => 'Proveedor', 'width' => 'sm', 'filter' => 'filterProvider', 'query' => 'filterByProvider'],
            'valid_from' => ['label' => 'Vigencia', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }

    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-list');
    }
}

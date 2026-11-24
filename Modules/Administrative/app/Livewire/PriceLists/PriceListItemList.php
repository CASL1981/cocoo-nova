<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\PriceLists;

use App\Contracts\RowImporter;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
use Illuminate\Auth\Access\AuthorizationException;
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
use Modules\Administrative\App\Imports\PriceListItemImporter;
use Modules\Administrative\App\Models\PriceList;
use Modules\Administrative\App\Models\PriceListItem;

/**
 * Panel derecho de Administrativo → Listas de precios: precios de la lista elegida, con importación
 * de la plantilla propia a esa lista.
 *
 * @property-read PriceList|null $priceList
 * @property-read bool $pricesLocked
 */
final class PriceListItemList extends Component
{
    use ExportsRows, HasAuthScopedSession, HasBulkRowActions, HasColumnFilters, HasColumnVisibility, HasSortableColumns,
        ImportsRows, Notifies, WithPagination;

    // Lista cuyos precios se muestran; solo la asigna el servidor por evento.
    #[Locked]
    public ?int $priceListId = null;

    #[Session(key: 'price-lists.items.filterCode-{authId}')]
    public string $filterCode = '';

    #[Session(key: 'price-lists.items.filterArticle-{authId}')]
    public string $filterArticle = '';

    #[Session(key: 'price-lists.items.perPage-{authId}')]
    public int $perPage = 10;

    /** @var list<string> */
    #[Session(key: 'price-lists.items.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'price-lists.items.sortBy-{authId}')]
    public string $sortBy = 'unit_price';

    #[Session(key: 'price-lists.items.sortDirection-{authId}')]
    public string $sortDirection = 'asc';

    public function mount(): void
    {
        Gate::authorize('viewAny', PriceListItem::class);
    }

    protected function rowModelClass(): string
    {
        return PriceListItem::class;
    }

    protected function computedRowsProperty(): string
    {
        return 'items';
    }

    #[On('price-list-selected')]
    public function setPriceList(int $priceListId): void
    {
        $this->priceListId = $priceListId;
        unset($this->priceList);
        $this->resetFilters();
    }

    /** Lista activa (incluida si está eliminada, para avisarlo). */
    #[Computed]
    public function priceList(): ?PriceList
    {
        return $this->priceListId === null ? null : PriceList::withTrashed()->with('provider:id,name')->find($this->priceListId);
    }

    /** La lista está inactiva o eliminada: sus precios no se modifican hasta activarla o restaurarla. */
    #[Computed]
    public function pricesLocked(): bool
    {
        return $this->priceList !== null && ! $this->priceList->pricesEditable();
    }

    /** El panel de listas cambió una lista (editar, activar, inactivar, eliminar, restaurar). */
    #[On('price-list-changed')]
    public function refreshPriceList(): void
    {
        unset($this->priceList, $this->pricesLocked, $this->items);
    }

    /** @return Builder<PriceListItem> */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(PriceListItem::query()->withTrashed()
            ->with('article:id,code,name,unit,brand')
            ->where('price_list_id', $this->priceListId));
    }

    /** @return LengthAwarePaginator<int, PriceListItem>|null */
    #[Computed]
    public function items(): ?LengthAwarePaginator
    {
        if ($this->priceListId === null) {
            return null;
        }

        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    #[On('price-list-item-saved')]
    public function refreshItems(): void
    {
        unset($this->items);
    }

    /** @param Builder<PriceListItem> $query */
    public function filterByCode(Builder $query, string $value): void
    {
        $query->whereHas('article', fn (Builder $article) => $article->where('code', 'like', '%'.mb_strtoupper($value).'%'));
    }

    /** @param Builder<PriceListItem> $query */
    public function filterByArticle(Builder $query, string $value): void
    {
        $query->whereHas('article', fn (Builder $article) => $article->where('name', 'like', "%{$value}%"));
    }

    protected function sortableColumns(): array
    {
        return ['unit_price', 'vat_rate'];
    }

    protected function importer(): RowImporter
    {
        $list = $this->priceList ?? throw new AuthorizationException('Elige una lista.');

        return new PriceListItemImporter($list);
    }

    /** Importar exige el permiso y una lista elegida activa y no eliminada. */
    protected function authorizeImport(): void
    {
        Gate::authorize('import', PriceListItem::class);
        abort_if($this->priceList === null || $this->pricesLocked, 403);
    }

    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->items);
        $this->dispatch('price-list-item-saved');
    }

    protected function exportFileName(): string
    {
        return 'precios-'.str($this->priceList->name ?? 'lista')->slug();
    }

    protected function exportHeadings(): array
    {
        return ['Código', 'Artículo', 'Unidad', 'Valor unitario antes de IVA', 'IVA %', 'Valor con IVA', 'Marca', 'Eliminado'];
    }

    /** @param PriceListItem $row */
    protected function exportRow(Model $row): array
    {
        return [
            $row->article?->code, $row->article?->name, $row->article?->unit, (float) $row->unit_price, (float) $row->vat_rate,
            $row->priceWithVat(), $row->article?->brand, $row->trashed() ? 'Sí' : 'No',
        ];
    }

    protected function columns(): array
    {
        return [
            'code' => ['label' => 'Código', 'filter' => 'filterCode', 'query' => 'filterByCode'],
            'article' => ['label' => 'Artículo', 'width' => 'lg', 'filter' => 'filterArticle', 'query' => 'filterByArticle', 'hideable' => false],
            'unit_price' => ['label' => 'Valor antes de IVA', 'filter' => null],
            'vat_rate' => ['label' => 'IVA', 'filter' => null],
            'total' => ['label' => 'Con IVA', 'filter' => null],
            'brand' => ['label' => 'Marca del artículo', 'width' => 'sm', 'filter' => null],
        ];
    }

    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-item-list');
    }
}

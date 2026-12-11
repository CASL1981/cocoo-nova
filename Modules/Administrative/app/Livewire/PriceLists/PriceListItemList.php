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
 * Eventos: escucha `price-list-selected` (cambia la lista mostrada), `price-list-changed` (la
 * lista cambió de estado y puede quedar bloqueada) y `price-list-item-saved`; emite
 * `price-list-item-saved` tras importar para que el panel izquierdo actualice el conteo.
 * Permisos de la línea `price-lists` vía PriceListItemPolicy; con la lista inactiva o eliminada
 * (`pricesLocked`) la vista oculta Agregar, Eliminar, Restaurar e Importar.
 *
 * @property-read PriceList|null $priceList
 * @property-read bool $pricesLocked
 */
final class PriceListItemList extends Component
{
    use ExportsRows, HasAuthScopedSession, HasBulkRowActions, HasColumnFilters, HasColumnVisibility, HasSortableColumns,
        ImportsRows, Notifies, WithPagination;

    // Lista cuyos precios se muestran; solo la asigna el servidor por evento.
    // null = aún no se ha elegido lista: el panel queda vacío (items() devuelve null).
    #[Locked]
    public ?int $priceListId = null;

    // Filtros, paginación, columnas ocultas y orden persistidos en sesión por usuario.
    // Orden por defecto: precio antes de IVA de menor a mayor.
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

    /**
     * Autoriza ver los precios (`price-lists-read`).
     */
    public function mount(): void
    {
        Gate::authorize('viewAny', PriceListItem::class);
    }

    /** Modelo sobre el que actúan las acciones masivas de HasBulkRowActions. */
    protected function rowModelClass(): string
    {
        return PriceListItem::class;
    }

    /** Propiedad #[Computed] que las acciones masivas refrescan tras actuar. */
    protected function computedRowsProperty(): string
    {
        return 'items';
    }

    /**
     * Muestra los precios de la lista elegida en el panel izquierdo y limpia los filtros de la
     * lista anterior.
     *
     * @param  int  $priceListId  Id de la lista seleccionada.
     */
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

    /**
     * Consulta común de la tabla y la exportación: precios de la lista elegida, incluidos los
     * eliminados (fila roja), con los datos del artículo.
     *
     * @return Builder<PriceListItem>
     */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(PriceListItem::query()->withTrashed()
            ->with('article:id,code,name,unit,brand')
            ->where('price_list_id', $this->priceListId));
    }

    /**
     * Página actual de precios; null mientras no se haya elegido una lista.
     *
     * @return LengthAwarePaginator<int, PriceListItem>|null
     */
    #[Computed]
    public function items(): ?LengthAwarePaginator
    {
        if ($this->priceListId === null) {
            return null;
        }

        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /**
     * Refresca la tabla tras guardar un precio en el modal (o tras importar).
     */
    #[On('price-list-item-saved')]
    public function refreshItems(): void
    {
        unset($this->items);
    }

    /**
     * Filtro de la columna Código: el código del artículo contiene el texto (en mayúscula, como se
     * guardan los códigos ART-0001).
     *
     * @param  Builder<PriceListItem>  $query
     */
    public function filterByCode(Builder $query, string $value): void
    {
        $query->whereHas('article', fn (Builder $article) => $article->where('code', 'like', '%'.mb_strtoupper($value).'%'));
    }

    /**
     * Filtro de la columna Artículo: el nombre del artículo contiene el texto.
     *
     * @param  Builder<PriceListItem>  $query
     */
    public function filterByArticle(Builder $query, string $value): void
    {
        $query->whereHas('article', fn (Builder $article) => $article->where('name', 'like', "%{$value}%"));
    }

    /** Columnas ordenables: solo las propias de la tabla de precios (código y artículo son de otra tabla). */
    protected function sortableColumns(): array
    {
        return ['unit_price', 'vat_rate'];
    }

    /**
     * Importador de la plantilla propia (article_code, unit_price, vat_rate) para la lista abierta;
     * sin lista elegida responde 403.
     */
    protected function importer(): RowImporter
    {
        $list = $this->priceList ?? throw new AuthorizationException('Elige una lista.');

        return new PriceListItemImporter($list);
    }

    /** Importar exige el permiso (`price-lists-import`) y una lista elegida activa y no eliminada. */
    protected function authorizeImport(): void
    {
        Gate::authorize('import', PriceListItem::class);
        abort_if($this->priceList === null || $this->pricesLocked, 403);
    }

    /**
     * Tras importar: limpia la selección, refresca la tabla y avisa al panel de listas (conteo).
     */
    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->items);
        $this->dispatch('price-list-item-saved');
    }

    /** Nombre del archivo: "precios-" + nombre de la lista en slug ("lista" si no hay ninguna elegida). */
    protected function exportFileName(): string
    {
        return 'precios-'.str($this->priceList->name ?? 'lista')->slug();
    }

    /** Encabezados de la exportación, en el mismo orden que exportRow(). */
    protected function exportHeadings(): array
    {
        return ['Código', 'Artículo', 'Unidad', 'Valor unitario antes de IVA', 'IVA %', 'Valor con IVA', 'Marca', 'Eliminado'];
    }

    /**
     * Fila exportada. Valor con IVA = valor unitario × (1 + IVA / 100), redondeado a 2 decimales
     * (PriceListItem::priceWithVat). Ej.: 10.000 con IVA 19 = 11.900.
     *
     * @return list<mixed>
     */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof PriceListItem) {
            return [];
        }

        return [
            $row->article?->code, $row->article?->name, $row->article?->unit, (float) $row->unit_price, (float) $row->vat_rate,
            $row->priceWithVat(), $row->article?->brand, $row->trashed() ? 'Sí' : 'No',
        ];
    }

    /**
     * Columnas de la tabla. Código y Artículo filtran con métodos propios (`query`) porque son datos
     * del artículo relacionado; la marca es la del artículo (las listas no guardan marca propia).
     */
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

    /** Vista del panel de precios. */
    public function render(): View
    {
        return view('administrative::livewire.price-lists.price-list-item-list');
    }
}

<?php

use App\Contracts\RowImporter;
use App\Enums\Status;
use App\Livewire\Concerns\DuplicatesRows;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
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
use Modules\Administrative\App\Imports\ArticleImporter;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\PriceListItem;
use Illuminate\Support\Collection;

/**
 * Administrativo → Artículos: catálogo de aseo, papelería y cafetería que piden los empleados.
 */
new #[Layout('layouts.app')] #[Title('Artículos')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, ImportsRows, DuplicatesRows, Notifies;

    #[Session(key: 'supply-articles.index.filterCode-{authId}')] public string $filterCode = '';
    #[Session(key: 'supply-articles.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'supply-articles.index.filterBrand-{authId}')] public string $filterBrand = '';
    #[Session(key: 'supply-articles.index.filterCategory-{authId}')] public string $filterCategory = '';
    #[Session(key: 'supply-articles.index.filterUnit-{authId}')] public string $filterUnit = '';
    #[Session(key: 'supply-articles.index.filterProvider-{authId}')] public string $filterProvider = '';
    #[Session(key: 'supply-articles.index.filterStocked-{authId}')] public string $filterStocked = '';
    #[Session(key: 'supply-articles.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'supply-articles.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'supply-articles.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'supply-articles.index.sortBy-{authId}')] public string $sortBy = 'name';
    #[Session(key: 'supply-articles.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    protected function rowModelClass(): string { return Article::class; }
    protected function computedRowsProperty(): string { return 'articles'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', Article::class);
    }

    /** Consulta base del listado y la exportación, incluidos los eliminados. */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Article::query()->withTrashed()->with('preferredProvider'));
    }

    #[Computed]
    public function articles(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /**
     * Precio vigente hoy de los artículos de la página (lista activa de su proveedor).
     *
     * @return Collection<int, PriceListItem>
     */
    #[Computed]
    public function currentPrices(): Collection
    {
        return PriceListItem::currentFor($this->articles->items(), today());
    }

    #[On('article-saved')]
    public function refreshArticles(): void
    {
        unset($this->articles);
    }

    /** Filtro de la columna Proveedor: nombre o NIT. */
    public function filterByProvider(Builder $query, string $value): void
    {
        $query->whereHas('preferredProvider', fn (Builder $provider) => $provider
            ->where(fn (Builder $inner) => $inner->where('name', 'like', "%{$value}%")->orWhere('identification', 'like', "{$value}%")));
    }

    /** Filtro de la columna Inventario propio: 1 = Sí, 0 = No. */
    public function filterByStocked(Builder $query, string $value): void
    {
        $query->where('is_stocked', $value === '1');
    }

    /** El proveedor es una relación: no se ordena por esa columna. */
    protected function sortableColumns(): array
    {
        return array_values(array_diff(array_keys($this->columns()), ['provider', 'price']));
    }

    protected function importer(): RowImporter
    {
        return new ArticleImporter;
    }

    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->articles);
    }

    protected function exportFileName(): string { return 'articulos-administrativos'; }

    protected function exportHeadings(): array
    {
        return ['Código', 'Nombre', 'Marca', 'Descripción', 'Categoría', 'Unidad', 'Proveedor', 'NIT del proveedor',
            'Precio vigente antes de IVA', 'IVA %', 'Inventario propio', 'Cantidad máxima por mes', 'Estado', 'Eliminado'];
    }

    /** @param Article $row */
    protected function exportRow(Model $row): array
    {
        $price = PriceListItem::currentFor([$row], today())->get($row->id);

        return [
            $row->code, $row->name, $row->brand, $row->description, $row->category, $row->unit,
            $row->preferredProvider?->name, $row->preferredProvider?->identification,
            $price ? (float) $price->unit_price : null, $price ? (float) $price->vat_rate : null,
            $row->is_stocked ? 'Sí' : 'No', $row->max_request_quantity, $row->status->label(), $row->trashed() ? 'Sí' : 'No',
        ];
    }

    /** Fuente única de verdad: encabezado, filtro y orden de cada columna. */
    protected function columns(): array
    {
        return [
            'code' => ['label' => 'Código', 'filter' => 'filterCode'],
            'name' => ['label' => 'Nombre', 'width' => 'xl', 'filter' => 'filterName', 'hideable' => false],
            'brand' => ['label' => 'Marca', 'width' => 'sm', 'filter' => 'filterBrand'],
            'category' => ['label' => 'Categoría', 'filter' => 'filterCategory', 'type' => 'select', 'options' => Article::categoryOptions()],
            'unit' => ['label' => 'Unidad', 'width' => 'md', 'filter' => 'filterUnit'],
            'provider' => ['label' => 'Proveedor', 'width' => 'lg', 'filter' => 'filterProvider', 'query' => 'filterByProvider'],
            'price' => ['label' => 'Precio vigente', 'filter' => null],
            'is_stocked' => ['label' => 'Inv. propio', 'filter' => 'filterStocked', 'type' => 'select', 'options' => ['1' => 'Sí', '0' => 'No'], 'query' => 'filterByStocked'],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => Status::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Artículos</h4>
            <p class="text-muted small mb-0">Aseo, papelería y cafetería que los empleados piden en las requisiciones.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->articles" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="supply-articles" :model-class="Article::class" :selected="$selected"
                                     :single-active="$this->singleActiveSelected()" :selected-count="$this->selectedCount()"
                                     create-event="open-article-create" edit-event="open-article-edit" edit-param="articleId" duplicable
                                     importable :import-errors="$importErrors" import-key-label="Código" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->articles->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->articles->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->articles->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->articles as $article)
                    <tr wire:key="article-{{ $article->id }}" class="{{ $this->rowStatusClass($article) }}">
                        <x-table.row-checkbox :id="$article->id" :selected="$selected" />
                        <td class="text-nowrap">{{ $article->code }} @if ($article->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td>
                            @if ($article->imageUrl())
                                <img src="{{ $article->imageUrl() }}" alt="" class="article-thumb" loading="lazy">
                            @else
                                <span class="article-thumb article-thumb-empty" aria-hidden="true"><i class="bi bi-image"></i></span>
                            @endif
                            {{ $article->name }}
                        </td>
                        <td>{{ $article->brand }}</td>
                        <td>{{ $article->category }}</td>
                        <td>{{ $article->unit }}</td>
                        <td>{{ $article->preferredProvider?->name }}</td>
                        @php $price = $this->currentPrices->get($article->id); @endphp
                        <td class="text-end text-nowrap">
                            @if ($price)
                                $ {{ number_format((float) $price->unit_price, 0, ',', '.') }} <span class="small text-body-secondary">+{{ \App\Support\VatRates::label($price->vat_rate) }}</span>
                            @elseif ($article->is_stocked)
                                <span class="text-body-secondary small">Inventario propio</span>
                            @else
                                <span class="badge bg-secondary">Sin precio</span>
                            @endif
                        </td>
                        <td class="text-center">@if ($article->is_stocked)<span class="badge bg-info">Sí</span>@else<span class="text-body-secondary">No</span>@endif</td>
                        <td class="text-center"><span class="badge {{ $article->status->badgeClass() }}">{{ $article->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:administrative::articles.article-form-modal />
</div>

<?php

use App\Contracts\RowImporter;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasRowSelection;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\ImportsRows;
use App\Livewire\Concerns\Notifies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Imports\KardexOpeningBalanceImporter;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\KardexMovement;

/**
 * Administrativo → Kardex: existencias de los artículos de inventario propio. Cada fila abre el
 * kardex del artículo (kardex.show), donde se registran y anulan los movimientos.
 */
new #[Layout('layouts.app')] #[Title('Kardex')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasRowSelection, HasColumnVisibility,
        HasColumnFilters, ExportsRows, ImportsRows, Notifies;

    #[Session(key: 'kardex.index.filterCode-{authId}')] public string $filterCode = '';
    #[Session(key: 'kardex.index.filterName-{authId}')] public string $filterName = '';
    #[Session(key: 'kardex.index.filterUnit-{authId}')] public string $filterUnit = '';
    #[Session(key: 'kardex.index.filterStock-{authId}')] public string $filterStock = '';
    #[Session(key: 'kardex.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'kardex.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'kardex.index.sortBy-{authId}')] public string $sortBy = 'name';
    #[Session(key: 'kardex.index.sortDirection-{authId}')] public string $sortDirection = 'asc';

    /** Autoriza la exportación con la línea de permisos kardex (no la de artículos). */
    protected function rowModelClass(): string { return KardexMovement::class; }

    public function mount(): void
    {
        Gate::authorize('viewAny', KardexMovement::class);
    }

    /** Artículos de inventario propio no eliminados, con la fecha de su último movimiento. */
    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(
            Article::query()->where('is_stocked', true)->withMax('kardexMovements as last_moved_on', 'moved_on')
        );
    }

    #[Computed]
    public function articles(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** Filtro de la columna Saldo: por reponer (en el mínimo o por debajo) o sin saldo. */
    public function filterByStock(Builder $query, string $value): void
    {
        match ($value) {
            'restock' => $query->whereNotNull('min_stock')->whereColumn('stock_quantity', '<=', 'min_stock'),
            'empty' => $query->where('stock_quantity', 0),
            default => null,
        };
    }

    /** La fecha del último movimiento es calculada: no se ordena por ella. */
    protected function sortableColumns(): array
    {
        return ['code', 'name', 'unit', 'stock_quantity', 'min_stock'];
    }

    protected function importer(): RowImporter
    {
        return new KardexOpeningBalanceImporter;
    }

    protected function afterImport(): void
    {
        $this->clearSelection();
        unset($this->articles);
    }

    protected function exportFileName(): string { return 'kardex-existencias'; }

    protected function exportHeadings(): array
    {
        return ['Código', 'Artículo', 'Unidad', 'Saldo', 'Stock mínimo', 'Por reponer', 'Último movimiento'];
    }

    /** @param Article $row */
    protected function exportRow(Model $row): array
    {
        $last = $row->getAttribute('last_moved_on');

        return [
            $row->code, $row->name, $row->unit, $row->stock_quantity, $row->min_stock, $row->needsRestock() ? 'Sí' : 'No',
            $last ? \Carbon\CarbonImmutable::parse($last)->format('d/m/Y') : null,
        ];
    }

    /** Fuente única de verdad: encabezado, filtro y orden de cada columna. */
    protected function columns(): array
    {
        return [
            'code' => ['label' => 'Código', 'filter' => 'filterCode'],
            'name' => ['label' => 'Artículo', 'width' => 'xl', 'filter' => 'filterName', 'hideable' => false],
            'unit' => ['label' => 'Unidad', 'width' => 'md', 'filter' => 'filterUnit'],
            'stock_quantity' => ['label' => 'Saldo', 'filter' => 'filterStock', 'type' => 'select',
                'options' => ['restock' => 'Por reponer', 'empty' => 'Sin saldo'], 'query' => 'filterByStock'],
            'min_stock' => ['label' => 'Mínimo', 'filter' => null],
            'last_moved_on' => ['label' => 'Último movimiento', 'filter' => null],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Kardex</h4>
            <p class="text-muted small mb-0">Existencias de los artículos de inventario propio. Abre un artículo para ver y registrar sus movimientos.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->articles" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="kardex" :model-class="Article::class" :selected="$selected"
                                     :selected-count="$this->selectedCount()" :toggle="false" :deletable="false" :restorable="false"
                                     importable :import-errors="$importErrors" import-key-label="Código del artículo" />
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
                    @php $last = $article->getAttribute('last_moved_on'); @endphp
                    <tr wire:key="kardex-article-{{ $article->id }}" @class(['table-warning' => $article->status->value === 'inactive'])>
                        <x-table.row-checkbox :id="$article->id" :selected="$selected" />
                        <td class="text-nowrap">{{ $article->code }}</td>
                        <td><a href="{{ route('kardex.show', $article) }}" wire:navigate>{{ $article->name }}</a></td>
                        <td>{{ $article->unit }}</td>
                        <td class="text-end">
                            @if ($article->needsRestock())
                                <span class="badge bg-danger" title="En el mínimo o por debajo: hay que reponer">{{ number_format($article->stock_quantity, 0, ',', '.') }}</span>
                            @else
                                {{ number_format($article->stock_quantity, 0, ',', '.') }}
                            @endif
                        </td>
                        <td class="text-end">{{ $article->min_stock !== null ? number_format($article->min_stock, 0, ',', '.') : '—' }}</td>
                        <td class="text-nowrap">{{ $last ? \Carbon\CarbonImmutable::parse($last)->format('d/m/Y') : 'Sin movimientos' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Sin artículos de inventario propio</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>
</div>

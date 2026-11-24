<?php

use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasRowSelection;
use App\Livewire\Concerns\HasSortableColumns;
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
use Modules\Administrative\App\Enums\PurchaseOrderGroup;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PurchaseOrder;

/**
 * Administrativo → Órdenes de compra (formato FO-400-28): listado de las órdenes generadas desde el consolidado y de
 * las libres. Cada número abre el detalle (purchase-orders.show), donde se revisa, aprueba, envía y recibe. Las
 * órdenes no se eliminan: se anulan.
 */
new #[Layout('layouts.app')] #[Title('Órdenes de compra')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasRowSelection, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'purchase-orders.index.filterNumber-{authId}')] public string $filterNumber = '';
    #[Session(key: 'purchase-orders.index.filterProvider-{authId}')] public string $filterProvider = '';
    #[Session(key: 'purchase-orders.index.filterPeriod-{authId}')] public string $filterPeriod = '';
    #[Session(key: 'purchase-orders.index.filterCategory-{authId}')] public string $filterCategory = '';
    #[Session(key: 'purchase-orders.index.filterGroup-{authId}')] public string $filterGroup = '';
    #[Session(key: 'purchase-orders.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'purchase-orders.index.filterSent-{authId}')] public string $filterSent = '';
    #[Session(key: 'purchase-orders.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'purchase-orders.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'purchase-orders.index.sortBy-{authId}')] public string $sortBy = 'id';
    #[Session(key: 'purchase-orders.index.sortDirection-{authId}')] public string $sortDirection = 'desc';

    protected function rowModelClass(): string { return PurchaseOrder::class; }

    public function mount(): void
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(PurchaseOrder::query()->with('period:id,name'));
    }

    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /** El número es texto (con prefijo): se busca por coincidencia; "Borrador" encuentra las que aún no tienen número. */
    public function filterByNumber(Builder $query, string $value): void
    {
        str_contains(mb_strtolower($value), 'borrador') ? $query->whereNull('number') : $query->where('number', 'like', "%{$value}%");
    }

    public function filterByPeriod(Builder $query, string $value): void
    {
        $query->where('period_id', (int) $value);
    }

    /** Enviada al proveedor = tiene fecha de envío (se conserva aunque después se reciba o se cierre). */
    public function filterBySent(Builder $query, string $value): void
    {
        $value === 'yes' ? $query->whereNotNull('sent_at') : $query->whereNull('sent_at');
    }

    protected function sortableColumns(): array
    {
        return ['id', 'provider_name', 'order_date', 'total', 'status', 'sent_at'];
    }

    protected function exportFileName(): string { return 'ordenes-de-compra'; }

    protected function exportHeadings(): array
    {
        return ['Número', 'Proveedor', 'NIT', 'Período', 'Categoría', 'Grupo', 'Fecha', 'Subtotal', 'IVA', 'Total', 'Estado', 'Enviada al proveedor', 'Enviada a'];
    }

    /** @return list<mixed> */
    protected function exportRow(Model $row): array
    {
        if (! $row instanceof PurchaseOrder) {
            return [];
        }

        return [
            $row->displayNumber(), $row->provider_name, $row->provider_nit, $row->period?->name, $row->category, $row->recipient_group?->label(),
            $row->order_date->format('d/m/Y'), $row->subtotal, $row->vat_total, $row->total, $row->status->label(),
            $row->sent_at?->format('d/m/Y H:i') ?? 'No', $row->sent_to,
        ];
    }

    protected function columns(): array
    {
        return [
            'id' => ['label' => 'Número', 'filter' => 'filterNumber', 'query' => 'filterByNumber', 'hideable' => false],
            'provider_name' => ['label' => 'Proveedor', 'width' => 'lg', 'filter' => 'filterProvider'],
            'period_id' => ['label' => 'Período', 'filter' => 'filterPeriod', 'type' => 'select', 'query' => 'filterByPeriod',
                'options' => Period::query()->orderByDesc('starts_on')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all()],
            'category' => ['label' => 'Categoría', 'filter' => 'filterCategory', 'type' => 'select', 'options' => Article::categoryOptions()],
            'recipient_group' => ['label' => 'Grupo', 'filter' => 'filterGroup', 'type' => 'select', 'options' => PurchaseOrderGroup::options()],
            'order_date' => ['label' => 'Fecha', 'filter' => null],
            'total' => ['label' => 'Total', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => PurchaseOrderStatus::options()],
            'sent_at' => ['label' => 'Enviada', 'filter' => 'filterSent', 'type' => 'select', 'query' => 'filterBySent',
                'options' => ['yes' => 'Enviada al proveedor', 'no' => 'Sin enviar']],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Órdenes de compra</h4>
            <p class="text-muted small mb-0">Se generan desde el Consolidado (por proveedor, categoría y período) o se crean libres. Abre el número para revisarla, aprobarla, enviarla o recibirla.</p>
        </div>

        <div class="card-body">
            <x-data-table :paginator="$this->orders" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="purchase-orders" :model-class="PurchaseOrder::class" :selected="$selected"
                                     :selected-count="$this->selectedCount()" :toggle="false" :deletable="false" :restorable="false"
                                     create-event="open-purchase-order-create" />
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->orders->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->orders->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->orders->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->orders as $order)
                    <tr wire:key="purchase-order-{{ $order->id }}" @class(['table-danger' => $order->status === PurchaseOrderStatus::Voided])>
                        <x-table.row-checkbox :id="$order->id" :selected="$selected" />
                        <td class="text-nowrap"><a href="{{ route('purchase-orders.show', $order) }}" wire:navigate class="fw-semibold">{{ $order->displayNumber() }}</a></td>
                        <td>{{ $order->provider_name }}</td>
                        <td class="text-nowrap">{{ $order->period?->name ?? 'Libre' }}</td>
                        <td>{{ $order->category }}</td>
                        <td class="text-nowrap">{{ $order->recipient_group?->label() }}</td>
                        <td class="text-nowrap">{{ $order->order_date->format('d/m/Y') }}</td>
                        <td class="text-end text-nowrap">$ {{ number_format($order->total, 0, ',', '.') }}</td>
                        <td><span class="badge {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span></td>
                        <td class="text-nowrap" data-sent="{{ $order->sent_at !== null ? 'yes' : 'no' }}">
                            @if ($order->sent_at !== null)
                                <x-tooltip :text="'Enviada a '.$order->sent_to.' el '.$order->sent_at->format('d/m/Y H:i')">
                                    <span class="text-success"><i class="bi bi-envelope-check-fill" aria-hidden="true"></i> {{ $order->sent_at->format('d/m/Y') }}</span>
                                </x-tooltip>
                            @else
                                <span class="text-muted"><i class="bi bi-envelope" aria-hidden="true"></i> Sin enviar</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">Sin órdenes de compra. Genéralas desde el Consolidado o crea una libre.</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <livewire:administrative::purchase-orders.purchase-order-form-modal />
</div>

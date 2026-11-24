<?php

use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasRowSelection;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Delivery;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;

/**
 * Administrativo → Mis requisiciones: el empleado (can_request_supplies) ve el período vigente con una tarjeta
 * por categoría (crear o abrir su requisición) y el historial de sus requisiciones. Con entregas sin confirmar
 * avisa y no deja crear (RequisitionDeliveries::ensureNoPendingReceipt).
 */
new #[Layout('layouts.app')] #[Title('Mis requisiciones')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasRowSelection, HasColumnVisibility, HasColumnFilters, Notifies;

    #[Session(key: 'my-requisitions.index.filterPeriod-{authId}')] public string $filterPeriod = '';
    #[Session(key: 'my-requisitions.index.filterCategory-{authId}')] public string $filterCategory = '';
    #[Session(key: 'my-requisitions.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'my-requisitions.index.perPage-{authId}')] public int $perPage = 10;
    #[Session(key: 'my-requisitions.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'my-requisitions.index.sortBy-{authId}')] public string $sortBy = 'id';
    #[Session(key: 'my-requisitions.index.sortDirection-{authId}')] public string $sortDirection = 'desc';

    public function mount(RequisitionWorkflow $workflow): void
    {
        Gate::authorize('createOwn', Requisition::class);

        // Sin cron: al abrir la pantalla, las ordinarias en borrador con el corte vencido quedan "No enviada".
        $workflow->markUnsubmitted();
    }

    #[Computed]
    public function period(): ?Period
    {
        return Period::active();
    }

    /**
     * Requisiciones del empleado en el período vigente, agrupadas por categoría.
     *
     * @return Collection<string, Collection<int, Requisition>>
     */
    #[Computed]
    public function currentByCategory(): Collection
    {
        if ($this->period === null) {
            return collect();
        }

        return Requisition::query()->where('period_id', $this->period->id)->where('user_id', Auth::id())
            ->withCount('items')->orderBy('type')->orderBy('id')->get()->groupBy('category');
    }

    /**
     * Entregas sin confirmar del empleado: mientras existan no puede crear ni enviar requisiciones (sin recibido
     * automático, decisión del 2026-11-20).
     *
     * @return Collection<int, Delivery>
     */
    #[Computed]
    public function pendingReceipts(): Collection
    {
        return Delivery::query()->pendingReceiptOf((int) Auth::id())->with('requisition:id,category,period_id')->orderBy('id')->get();
    }

    /** @return array<string, string> */
    #[Computed]
    public function categories(): array
    {
        return Article::categoryOptions();
    }

    public function create(string $category, RequisitionWorkflow $workflow): void
    {
        Gate::authorize('createOwn', Requisition::class);
        $period = $this->period ?? abort(404);

        try {
            $requisition = $workflow->create(Auth::user(), $period, $category);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first() ?? 'No se pudo crear la requisición.');

            return;
        }

        $this->redirectRoute('my-requisitions.show', $requisition, navigate: true);
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Requisition::query()->where('user_id', Auth::id())->with('period:id,name')->withCount('items'));
    }

    #[Computed]
    public function requisitions(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    public function filterByPeriod(Builder $query, string $value): void
    {
        $query->where('period_id', (int) $value);
    }

    protected function sortableColumns(): array
    {
        return ['id', 'category', 'type', 'status', 'submitted_at'];
    }

    protected function columns(): array
    {
        return [
            'id' => ['label' => 'N°', 'filter' => null],
            'period' => ['label' => 'Período', 'filter' => 'filterPeriod', 'type' => 'select', 'query' => 'filterByPeriod',
                'options' => Period::query()->orderByDesc('starts_on')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all()],
            'category' => ['label' => 'Categoría', 'filter' => 'filterCategory', 'type' => 'select', 'options' => $this->categories],
            'type' => ['label' => 'Tipo', 'filter' => null],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => RequisitionStatus::options()],
            'submitted_at' => ['label' => 'Enviada', 'filter' => null],
        ];
    }
};
?>

<div x-data>
    <div class="card mb-4">
        <div class="card-header">
            <h4 class="card-title mb-0">Mis requisiciones</h4>
            @if ($this->period)
                <p class="text-muted small mb-0">
                    Período <strong>{{ $this->period->name }}</strong> · pedidos del <strong>{{ $this->period->opens_on->format('d/m/Y') }}</strong> al <strong>{{ $this->period->cutoff_on->format('d/m/Y') }}</strong>
                    <span class="badge {{ $this->period->phaseBadgeClass() }} ms-1">{{ $this->period->phaseLabel() }}</span>
                </p>
            @endif
        </div>
        <div class="card-body">
            @if ($this->pendingReceipts->isNotEmpty())
                <div class="alert alert-warning py-2 small" id="my-requisitions-pending-receipt" role="alert">
                    <i class="bi bi-box-seam"></i> <strong>Tienes entregas sin confirmar</strong>
                    (@foreach ($this->pendingReceipts as $delivery)<a href="{{ route('my-requisitions.show', $delivery->requisition_id) }}" wire:navigate class="alert-link">{{ $delivery->requisition?->number() }}</a>@if (! $loop->last), @endif @endforeach):
                    ábrelas y confirma el recibido. Mientras no lo hagas no puedes crear ni enviar requisiciones.
                </div>
            @endif
            @if ($this->period === null)
                <p class="text-body-secondary mb-0">No hay un período de requisiciones vigente. Administrativa lo publica en Períodos.</p>
            @else
                <p class="small text-body-secondary">Haz una requisición por categoría. Envíala a más tardar en la fecha de corte; lo que pidas llega para el período {{ $this->period->name }}.</p>
                <div class="row g-3" id="my-requisitions-categories">
                    @foreach ($this->categories as $category)
                        @php
                            $mine = $this->currentByCategory->get($category, collect());
                            $ordinary = $mine->firstWhere('type', RequisitionType::Ordinary);
                        @endphp
                        <div class="col-md-6 col-xl-4" wire:key="category-{{ $category }}">
                            <div class="card h-100 border requisition-category-card">
                                <div class="card-body">
                                    <h5 class="mb-3">{{ $category }}</h5>
                                    @if ($ordinary)
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span>
                                                <span class="badge {{ $ordinary->status->badgeClass() }}">{{ $ordinary->status->label() }}</span>
                                                <span class="small text-body-secondary ms-1">{{ $ordinary->getAttribute('items_count') }} artículo(s)</span>
                                            </span>
                                            <a href="{{ route('my-requisitions.show', $ordinary) }}" wire:navigate class="btn btn-sm btn-outline-primary">Abrir</a>
                                        </div>
                                    @elseif ($this->period->acceptsOrdinaryRequisitions() && $this->pendingReceipts->isNotEmpty())
                                        <span class="small text-body-secondary">Confirma primero el recibido de tus entregas pendientes.</span>
                                    @elseif ($this->period->acceptsOrdinaryRequisitions())
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="create(@js($category))"
                                                id="create-{{ \Illuminate\Support\Str::slug($category) }}">
                                            <i class="bi bi-plus-lg"></i> Crear requisición
                                        </button>
                                    @else
                                        <span class="small text-body-secondary">Sin requisición ordinaria (ya pasó el corte).</span>
                                    @endif

                                    @foreach ($mine->where('type', RequisitionType::Extraordinary) as $extra)
                                        <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top" wire:key="extra-{{ $extra->id }}">
                                            <span class="small"><span class="badge bg-warning text-dark">Extraordinaria</span>
                                                <span class="badge {{ $extra->status->badgeClass() }}">{{ $extra->status->label() }}</span></span>
                                            <a href="{{ route('my-requisitions.show', $extra) }}" wire:navigate class="btn btn-sm btn-outline-primary">Abrir</a>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Historial</h5></div>
        <div class="card-body">
            <x-data-table :paginator="$this->requisitions" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="my-requisitions" :model-class="Requisition::class" :selected="$selected" :toggle="false"
                                     :deletable="false" :restorable="false" :exportable="false" />
                </x-slot:toolbar-right>
                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->requisitions->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->requisitions->pluck('id')->all())" />
                </x-slot:before-table>
                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->requisitions->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>
                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->requisitions as $requisition)
                    <tr wire:key="my-requisition-{{ $requisition->id }}">
                        <x-table.row-checkbox :id="$requisition->id" :selected="$selected" />
                        <td class="text-nowrap"><a href="{{ route('my-requisitions.show', $requisition) }}" wire:navigate>{{ $requisition->number() }}</a></td>
                        <td>{{ $requisition->period?->name }}</td>
                        <td>{{ $requisition->category }}</td>
                        <td>{{ $requisition->type->label() }}</td>
                        <td><span class="badge {{ $requisition->status->badgeClass() }}">{{ $requisition->status->label() }}</span></td>
                        <td class="text-nowrap">{{ $requisition->submitted_at?->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Aún no tienes requisiciones</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>
</div>

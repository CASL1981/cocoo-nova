<?php

use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\Notifies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Administrative\App\Actions\GeneratePurchaseOrders;
use Modules\Administrative\App\Actions\RequisitionDeliveries;
use Modules\Administrative\App\Actions\RequisitionManagement;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Exports\RequisitionConsolidationExport;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\RequisitionLog;
use Modules\Administrative\App\Support\RequisitionConsolidation;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Consolidado de requisiciones por período y categoría (paso 9): artículo × C.U. con lo aprobado, el saldo del
 * kardex, lo que sale del inventario y lo que se compra (proveedor y precio vigente). Desde aquí Administrativa
 * inicia la gestión (supply-periods-process): congela las cantidades y las requisiciones pasan a En gestión.
 */
new #[Layout('layouts.app')] #[Title('Consolidado de requisiciones')] class extends Component
{
    use HasAuthScopedSession, Notifies;

    #[Session(key: 'supply-periods.consolidation.periodId-{authId}')]
    public ?int $periodId = null;

    #[Session(key: 'supply-periods.consolidation.category-{authId}')]
    public string $category = '';

    // Búsqueda en la tabla (filtra en memoria las filas del consolidado; el Excel sigue completo).
    public string $searchArticle = '';

    public string $searchProvider = '';

    // Modal "Entregar disponible" (entrega masiva).
    public bool $showBulkDelivery = false;

    /** @var list<string> ids de las requisiciones marcadas */
    public array $bulkIds = [];

    public string $bulkDeliveredOn = '';

    public string $bulkObservations = '';

    public function mount(RequisitionWorkflow $workflow): void
    {
        Gate::authorize('viewAny', Requisition::class);
        $workflow->markUnsubmitted();

        // Primera visita (o período eliminado): el período de trabajo de hoy y la primera categoría.
        if ($this->periodId === null || ! Period::query()->whereKey($this->periodId)->exists()) {
            $this->periodId = Period::active()?->id;
        }

        if (! array_key_exists($this->category, $this->categoryOptions())) {
            $this->category = (string) array_key_first($this->categoryOptions());
        }
    }

    /** @return array<int, string> */
    public function periodOptions(): array
    {
        return Period::query()->orderByDesc('starts_on')->pluck('name', 'id')->all();
    }

    /** @return array<string, string> */
    public function categoryOptions(): array
    {
        return Article::categoryOptions();
    }

    /**
     * Una caja por categoría con lo que tiene en el período: aprobadas por iniciar, en gestión o entregadas y
     * enviadas sin revisar.
     *
     * @return array<string, array{icon: string, approved: int, managed: int, pending: int}>
     */
    #[Computed]
    public function categorySummaries(): array
    {
        $counts = Requisition::query()->where('period_id', $this->periodId)
            ->selectRaw('category, status, count(*) as total')->groupBy('category', 'status')->get()
            ->groupBy('category');

        return collect($this->categoryOptions())->mapWithKeys(function (string $label, string $category) use ($counts): array {
            $byStatus = $counts->get($category, collect())->mapWithKeys(fn ($row) => [$row->getRawOriginal('status') => (int) $row->getAttribute('total')]);
            $sum = fn (array $statuses) => (int) collect($statuses)->sum(fn (RequisitionStatus $status) => $byStatus[$status->value] ?? 0);

            return [$category => [
                'icon' => Article::categoryIcon($category),
                'approved' => $sum(RequisitionStatus::approvedPendingManagement()),
                'managed' => $sum(RequisitionStatus::managed()),
                'pending' => $sum([RequisitionStatus::Submitted]),
            ]];
        })->all();
    }

    public function selectCategory(string $category): void
    {
        abort_unless(array_key_exists($category, $this->categoryOptions()), 404);
        $this->category = $category;
        $this->updated('category');
    }

    #[Computed]
    public function period(): ?Period
    {
        return $this->periodId === null ? null : Period::query()->find($this->periodId);
    }

    /** @return array<string, mixed>|null */
    #[Computed]
    public function report(): ?array
    {
        return $this->period === null || $this->category === '' ? null : app(RequisitionConsolidation::class)->for($this->period, $this->category);
    }

    /**
     * Filas del consolidado que coinciden con la búsqueda: artículo por nombre o código (sin tildes ni mayúsculas)
     * y proveedor exacto ("none" = sin proveedor).
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function rows(): array
    {
        $rows = $this->report['rows'] ?? [];
        $needle = str(trim($this->searchArticle))->ascii()->lower()->value();

        return array_values(array_filter($rows, function (array $row) use ($needle): bool {
            $matchesArticle = $needle === '' || str_contains(str($row['name'].' '.$row['code'])->ascii()->lower()->value(), $needle);
            $matchesProvider = match ($this->searchProvider) {
                '' => true,
                'none' => $row['provider'] === null,
                default => $row['provider'] === $this->searchProvider,
            };

            return $matchesArticle && $matchesProvider;
        }));
    }

    /** @return array<string, string> proveedores presentes en el consolidado */
    public function providerOptions(): array
    {
        $providers = collect($this->report['rows'] ?? [])->pluck('provider');
        $options = $providers->filter()->unique()->sort()->mapWithKeys(fn ($name) => [(string) $name => (string) $name])->all();

        return $providers->contains(null) ? [...$options, 'none' => 'Sin proveedor'] : $options;
    }

    public function updatedSearchArticle(): void
    {
        unset($this->rows);
    }

    public function updatedSearchProvider(): void
    {
        unset($this->rows);
    }

    /** @return list<string> */
    #[Computed]
    public function blockers(): array
    {
        return $this->period === null ? [] : app(RequisitionManagement::class)->blockers($this->period, $this->category);
    }

    #[Computed]
    public function started(): bool
    {
        return $this->period !== null && app(RequisitionManagement::class)->started($this->period->id, $this->category);
    }

    /**
     * Requisiciones del período y la categoría con algo disponible para entregar (inventario o compra recibida).
     *
     * @return list<array{requisition: Requisition, lines: int, units: int}>
     */
    #[Computed]
    public function deliverable(): array
    {
        return $this->started ? app(RequisitionDeliveries::class)->availableFor((int) $this->periodId, $this->category) : [];
    }

    public function openBulkDelivery(): void
    {
        Gate::authorize('manage', Requisition::class);

        $this->bulkIds = array_map(fn (array $row) => (string) $row['requisition']->id, $this->deliverable);
        $this->bulkDeliveredOn = today()->toDateString();
        $this->bulkObservations = '';
        $this->resetErrorBag();
        $this->showBulkDelivery = true;
    }

    /** Registra una entrega por cada requisición marcada con todo lo disponible. */
    public function saveBulkDelivery(RequisitionDeliveries $deliveries): void
    {
        Gate::authorize('manage', Requisition::class);
        $this->validate([
            'bulkIds' => ['required', 'array', 'min:1'],
            'bulkIds.*' => ['integer'],
            'bulkDeliveredOn' => ['required', 'date', 'before_or_equal:today'],
            'bulkObservations' => ['nullable', 'string', 'max:1000'],
        ], ['bulkIds.required' => 'Marca al menos una requisición.', 'bulkIds.min' => 'Marca al menos una requisición.'],
            ['bulkDeliveredOn' => 'fecha de entrega', 'bulkObservations' => 'observación']);

        try {
            $result = $deliveries->deliverAvailable((int) $this->periodId, $this->category, $this->bulkIds, $this->bulkDeliveredOn, $this->bulkObservations);
        } catch (ValidationException $e) {
            $this->addError('bulkIds', (string) collect($e->errors())->flatten()->first());

            return;
        }

        $this->showBulkDelivery = false;
        unset($this->report, $this->deliverable);

        if ($result['delivered'] !== []) {
            $this->toastSuccess(count($result['delivered']).' entrega(s) registrada(s). Cada empleado recibió el aviso para confirmar el recibido.');
        }

        foreach ($result['failed'] as $number => $reason) {
            $this->toastError("{$number} no se entregó: {$reason}");
        }
    }

    /** Queda algo que llevar a una orden de compra nueva (si no, se oculta "Generar órdenes de compra"). */
    #[Computed]
    public function canGenerateOrders(): bool
    {
        return $this->started && $this->period !== null
            && app(GeneratePurchaseOrders::class)->hasOrderable($this->period, $this->category);
    }

    /** Quién y cuándo inició la gestión (primer registro "Gestión iniciada" del período y la categoría). */
    #[Computed]
    public function startedLog(): ?RequisitionLog
    {
        if (! $this->started) {
            return null;
        }

        return RequisitionLog::query()->where('action', RequisitionLogAction::ManagementStarted)
            ->whereHas('requisition', fn ($query) => $query->where('period_id', $this->periodId)->where('category', $this->category))
            ->with('creator:id,name,lastname')->orderBy('id')->first();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['periodId', 'category'], true)) {
            unset($this->period, $this->report, $this->blockers, $this->started, $this->startedLog, $this->categorySummaries, $this->canGenerateOrders, $this->deliverable, $this->rows);
            $this->reset('searchArticle', 'searchProvider');
        }
    }

    public function start(RequisitionManagement $management): void
    {
        Gate::authorize('manage', Requisition::class);
        $period = $this->period ?? abort(404);

        try {
            $count = $management->start($period, $this->category);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->report, $this->blockers, $this->started, $this->startedLog, $this->categorySummaries);
        $this->toastSuccess("Gestión iniciada: {$count} requisición(es) de {$this->category} pasaron a En gestión.");
    }

    /** Genera las órdenes de compra de lo que falta por comprar (una por proveedor y grupo de C.U.). */
    public function generateOrders(GeneratePurchaseOrders $generator): void
    {
        Gate::authorize('create', PurchaseOrder::class);
        $period = $this->period ?? abort(404);

        try {
            ['orders' => $orders, 'skipped' => $skipped] = $generator->execute($period, $this->category);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->report, $this->canGenerateOrders);
        $numbers = collect($orders)->map(fn (PurchaseOrder $order) => $order->displayNumber())->implode(', ');
        $this->toastSuccess(count($orders)." orden(es) de compra en borrador: {$numbers}.");

        if ($skipped !== []) {
            $this->toastError('Sin proveedor preferido (no se pidieron): '.implode(', ', $skipped).'.');
        }
    }

    public function export(): BinaryFileResponse
    {
        Gate::authorize('viewAny', Requisition::class);
        $period = $this->period ?? abort(404);
        $report = $this->report ?? abort(404);

        return Excel::download(new RequisitionConsolidationExport($report, "Consolidado de {$this->category} · {$period->name}"),
            'consolidado-'.str($this->category)->slug().'-'.str($period->name)->slug().'.xlsx');
    }
};
?>

@php $report = $this->report; $money = fn (int|float|null $value) => $value === null ? '—' : '$ '.number_format($value, 0, ',', '.'); @endphp
<div x-data>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h4 class="card-title mb-0">Consolidado de requisiciones</h4>
                <p class="text-muted small mb-0">Lo aprobado por artículo y C.U.: qué sale del inventario y qué hay que comprar.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('supply-periods.requisitions') }}" wire:navigate class="btn btn-sm btn-outline-secondary" id="consolidation-requisitions">
                    <i class="bi bi-list-check"></i> Requisiciones para entregar
                </a>
                @if ($report)
                    <x-tooltip text="Exportar a Excel (consolidado y una hoja por proveedor)">
                        <button type="button" wire:click="export" class="btn btn-sm btn-outline-success" id="consolidation-export" aria-label="Exportar a Excel">
                            <i class="bi bi-file-earmark-excel"></i> Excel
                        </button>
                    </x-tooltip>
                @endif
                @if ($this->started)
                    @can('purchase-orders-read')
                        <a href="{{ route('purchase-orders.index') }}" wire:navigate class="btn btn-sm btn-outline-secondary" id="consolidation-orders">
                            <i class="bi bi-receipt"></i> Órdenes de compra
                        </a>
                    @endcan
                    @if ($this->canGenerateOrders)
                    @can('create', \Modules\Administrative\App\Models\PurchaseOrder::class)
                        <button type="button" class="btn btn-sm btn-primary" id="consolidation-generate-orders"
                                x-on:click="confirmAction({ title: 'Generar órdenes de compra', text: 'Se crea un borrador por proveedor para Oficina Principal y otro para Farmacias con lo que falta por comprar.', icon: 'question', confirmButtonText: 'Sí, generar' }).then(() => $wire.generateOrders()).catch(() => {})">
                            <i class="bi bi-receipt"></i> Generar órdenes de compra
                        </button>
                    @endcan
                    @endif
                    @if ($this->deliverable !== [])
                        @can('manage', \Modules\Administrative\App\Models\Requisition::class)
                            <button type="button" class="btn btn-sm btn-success" wire:click="openBulkDelivery" id="consolidation-bulk-deliver">
                                <i class="bi bi-truck"></i> Entregar disponible
                            </button>
                        @endcan
                    @endif
                @endif
                @can('manage', \Modules\Administrative\App\Models\Requisition::class)
                    @if (! $this->started)
                        <button type="button" class="btn btn-sm btn-primary" id="consolidation-start" @disabled($this->blockers !== [])
                                x-on:click="confirmAction({ title: 'Iniciar gestión', text: 'Se congelan las cantidades de inventario y de compra, y las requisiciones aprobadas pasan a En gestión.', icon: 'question', confirmButtonText: 'Sí, iniciar' }).then(() => $wire.start()).catch(() => {})">
                            <i class="bi bi-play-circle"></i> Iniciar gestión
                        </button>
                    @endif
                @endcan
            </div>
        </div>

        <div class="card-body">
            <div class="row g-3 mb-3" id="consolidation-filters">
                <div class="col-md-4">
                    <x-forms.select name="periodId" id="consolidation-period" label="Período" :options="$this->periodOptions()" model-modifier="live" />
                </div>
            </div>

            <div class="consolidation-categories mb-3" id="consolidation-categories" role="group" aria-label="Categoría">
                @foreach ($this->categorySummaries as $name => $summary)
                    <button type="button" wire:key="category-tile-{{ md5($name) }}" wire:click="selectCategory(@js($name))"
                            @class(['consolidation-category', 'is-active' => $category === $name]) aria-pressed="{{ $category === $name ? 'true' : 'false' }}"
                            id="category-tile-{{ \Illuminate\Support\Str::slug($name) }}">
                        <span class="consolidation-category-icon"><i class="bi {{ $summary['icon'] }}"></i></span>
                        <span class="consolidation-category-body">
                            <span class="consolidation-category-name">{{ $name }}</span>
                            <span class="consolidation-category-meta">
                                @if ($summary['managed'] > 0)
                                    <span class="text-primary">En gestión · {{ $summary['managed'] }}</span>
                                @else
                                    {{ $summary['approved'] }} aprobada(s)
                                @endif
                                @if ($summary['pending'] > 0)
                                    · <span class="text-danger">{{ $summary['pending'] }} sin revisar</span>
                                @endif
                            </span>
                        </span>
                    </button>
                @endforeach
            </div>

            @if ($report === null)
                <p class="text-muted text-center py-5 mb-0">Elige un período y una categoría.</p>
            @else
                <div class="d-flex flex-wrap gap-3 small mb-3" id="consolidation-summary">
                    <span><span class="badge bg-primary">{{ $report['approved'] }}</span> aprobada(s) por iniciar</span>
                    <span><span class="badge bg-dark">{{ $report['managed'] }}</span> en gestión o entregadas</span>
                    <span><span @class(['badge', 'bg-danger' => $report['pending'] > 0, 'bg-secondary' => $report['pending'] === 0])>{{ $report['pending'] }}</span> enviada(s) sin revisar</span>
                    @if ($this->startedLog)
                        <span class="text-body-secondary"><i class="bi bi-play-circle"></i> Gestión iniciada el {{ $this->startedLog->created_at?->format('d/m/Y H:i') }}
                            @if ($this->startedLog->creator) por {{ $this->startedLog->creator->fullName() }} @endif</span>
                    @endif
                </div>

                @if (! $this->started && $this->blockers !== [])
                    @can('manage', \Modules\Administrative\App\Models\Requisition::class)
                        <div class="alert alert-warning py-2 small" id="consolidation-blockers">
                            <strong>Aún no se puede iniciar la gestión:</strong>
                            <ul class="mb-0">@foreach ($this->blockers as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>
                        </div>
                    @endcan
                @elseif (! $this->started && $report['rows'] !== [])
                    <div class="alert alert-info py-2 small">Vista previa: "De inventario" usa el saldo disponible de hoy. Al iniciar la gestión las cantidades quedan congeladas.</div>
                @endif

                @if ($report['rows'] !== [])
                    <div class="row g-2 mb-3" id="consolidation-search">
                        <div class="col-md-5">
                            <label class="visually-hidden" for="consolidation-search-article">Buscar artículo</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
                                <input type="search" class="form-control" id="consolidation-search-article" placeholder="Buscar artículo por nombre o código"
                                       wire:model.live.debounce.300ms="searchArticle">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="visually-hidden" for="consolidation-search-provider">Proveedor</label>
                            <select class="form-select form-select-sm" id="consolidation-search-provider" wire:model.live="searchProvider">
                                <option value="">Todos los proveedores</option>
                                @foreach ($this->providerOptions() as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-center small text-body-secondary">
                            {{ count($this->rows) }} de {{ count($report['rows']) }} artículo(s)
                            @if ($searchArticle !== '' || $searchProvider !== '')
                                <button type="button" class="btn btn-link btn-sm p-0 ms-2" wire:click="$set('searchArticle', ''); $set('searchProvider', '')" id="consolidation-search-clear">Limpiar</button>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="table-fit">
                    <div class="table-scroll-10 border rounded" wire:loading.class="opacity-50">
                        <table class="table table-striped align-middle mb-0" id="consolidation-table">
                            <thead>
                                <tr>
                                    <th>Artículo</th>
                                    @foreach ($report['servicePoints'] as $pointId => $label)
                                        <th class="col-fit text-end" wire:key="consolidation-point-{{ $pointId }}">{{ $label }}</th>
                                    @endforeach
                                    <th class="col-fit text-end">Total</th>
                                    <th class="col-fit text-end">Saldo</th>
                                    <th class="col-fit text-end">De inventario</th>
                                    <th class="col-fit text-end">A comprar</th>
                                    <th>Proveedor</th>
                                    <th class="col-fit text-end">Precio</th>
                                    <th class="col-fit text-end">IVA</th>
                                    <th class="col-fit text-end">Valor a comprar</th>
                                    <th class="col-fit">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->rows as $row)
                                    <tr wire:key="consolidation-row-{{ $row['article_id'] }}">
                                        <td><span class="fw-semibold">{{ $row['name'] }}</span>
                                            <div class="small text-body-secondary">{{ $row['code'] }} · {{ $row['unit'] }}</div></td>
                                        @foreach ($row['quantities'] as $quantity)
                                            <td @class(['col-fit text-end', 'text-muted' => $quantity === 0])>{{ number_format($quantity) }}</td>
                                        @endforeach
                                        <td class="col-fit text-end fw-bold">{{ number_format($row['total']) }}</td>
                                        <td class="col-fit text-end">{{ $row['stock'] === null ? '—' : number_format($row['stock']) }}</td>
                                        <td class="col-fit text-end">{{ number_format($row['from_stock']) }}</td>
                                        <td @class(['col-fit text-end', 'fw-bold text-primary' => $row['to_purchase'] > 0])>{{ number_format($row['to_purchase']) }}</td>
                                        <td class="small">{{ $row['provider'] ?? 'Sin proveedor' }}</td>
                                        <td class="col-fit text-end">{{ $money($row['unit_price']) }}</td>
                                        <td class="col-fit text-end" title="{{ $row['vat_rate'] !== null ? number_format($row['vat_rate'], 0).' % · '.$money($row['unit_vat']).' por unidad' : '' }}">{{ $row['to_purchase'] > 0 ? $money($row['purchase_vat']) : '—' }}</td>
                                        <td class="col-fit text-end">{{ $row['to_purchase'] > 0 ? $money($row['purchase_value']) : '—' }}</td>
                                        <td class="col-fit">
                                            <span class="badge {{ $row['status_class'] }}">{{ $row['status'] }}</span>
                                            @if ($row['status_detail'])<div class="small text-body-secondary text-nowrap">{{ $row['status_detail'] }}</div>@endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ count($report['servicePoints']) + 10 }}" class="text-center text-muted py-4">
                                        {{ $report['rows'] === [] ? "No hay requisiciones aprobadas de {$category} en este período." : 'Ningún artículo coincide con la búsqueda.' }}
                                    </td></tr>
                                @endforelse
                            </tbody>
                            @if ($this->rows !== [])
                                <tfoot>
                                    <tr class="fw-bold">
                                        <td colspan="{{ count($report['servicePoints']) + 7 }}" class="text-end">Valor estimado a comprar</td>
                                        <td class="col-fit text-end">{{ $money((int) collect($this->rows)->sum('purchase_vat')) }}</td>
                                        <td class="col-fit text-end">{{ $money((int) collect($this->rows)->sum('purchase_value')) }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <x-modal wire-model="showBulkDelivery" title="Entregar disponible" :subtitle="$category.' · '.($this->period?->name ?? '')" icon="bi-truck" size="lg">
        <div class="modal-body">
        <p class="small text-body-secondary">
            Se registra una entrega por requisición con <strong>todo lo disponible</strong> (inventario y lo comprado que ya llegó).
            Los artículos de kardex salen del inventario a nombre de cada empleado y cada uno recibe el aviso para confirmar su recibido.
            Lo que falta por comprar queda pendiente. Para entregar menos o registrar un motivo de no entrega, hazlo desde la requisición.
        </p>
        @error('bulkIds')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
        <div class="table-responsive border rounded document-lines-table mb-3">
            <table class="table align-middle mb-0" id="bulk-delivery-lines">
                <thead>
                    <tr>
                        <th class="col-fit"><span class="visually-hidden">Incluir</span></th>
                        <th class="col-fit">Requisición</th>
                        <th>Empleado</th>
                        <th class="col-fit">C.U.</th>
                        <th class="col-fit text-end">Artículos</th>
                        <th class="col-fit text-end">Unidades</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->deliverable as $row)
                        @php $requisition = $row['requisition']; @endphp
                        <tr wire:key="bulk-delivery-{{ $requisition->id }}">
                            <td><input type="checkbox" class="form-check-input" value="{{ $requisition->id }}" wire:model="bulkIds" id="bulk-delivery-{{ $requisition->id }}"
                                       aria-label="Incluir {{ $requisition->number() }}"></td>
                            <td class="text-nowrap"><a href="{{ route('my-requisitions.show', $requisition) }}" wire:navigate>{{ $requisition->number() }}</a></td>
                            <td>{{ $requisition->user?->fullName() }}</td>
                            <td class="text-nowrap">{{ $requisition->servicePoint?->code }}</td>
                            <td class="text-end">{{ $row['lines'] }}</td>
                            <td class="text-end">{{ number_format($row['units']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="row g-3">
            <div class="col-md-4"><x-forms.input name="bulkDeliveredOn" id="bulk-delivered-on" label="Fecha de entrega" type="date" required /></div>
            <div class="col-md-8"><x-forms.input name="bulkObservations" id="bulk-observations" label="Observación" hint="Por ejemplo, la ruta, el transportador o la guía." /></div>
        </div>
        </div>

        <x-slot:footer>
            <x-forms.modal-actions submit="saveBulkDelivery" submit-label="Registrar entregas" submit-icon="bi-truck" />
        </x-slot:footer>
    </x-modal>
</div>

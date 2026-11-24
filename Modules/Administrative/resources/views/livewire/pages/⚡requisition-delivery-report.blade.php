<?php

use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionDeliverySituation;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Exports\ReportSheet;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Support\RequisitionDeliveryReport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reportes → Administrativo → Entregas de requisiciones por período (decisiones del 2026-11-23): una fila por
 * requisición realizada en el período, con a quién ya se le envió y quién no ha confirmado el recibido.
 * Las filas se arman en memoria (RequisitionDeliveryReport, con cálculos de entregas y días hábiles); filtros,
 * orden y paginación se aplican sobre ese arreglo y la exportación usa los mismos filtros.
 * Permiso: supply-periods-read (RequisitionPolicy::viewAny).
 */
new #[Layout('layouts.app')] #[Title('Entregas de requisiciones por período')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasColumnFilters, HasColumnVisibility;

    #[Session(key: 'reports.requisition-deliveries.periodId-{authId}')] public ?int $periodId = null;
    #[Session(key: 'reports.requisition-deliveries.filterEmployee-{authId}')] public string $filterEmployee = '';
    #[Session(key: 'reports.requisition-deliveries.filterPosition-{authId}')] public string $filterPosition = '';
    #[Session(key: 'reports.requisition-deliveries.filterProcess-{authId}')] public string $filterProcess = '';
    #[Session(key: 'reports.requisition-deliveries.filterServicePoint-{authId}')] public string $filterServicePoint = '';
    #[Session(key: 'reports.requisition-deliveries.filterCategory-{authId}')] public string $filterCategory = '';
    #[Session(key: 'reports.requisition-deliveries.filterNumber-{authId}')] public string $filterNumber = '';
    #[Session(key: 'reports.requisition-deliveries.filterType-{authId}')] public string $filterType = '';
    #[Session(key: 'reports.requisition-deliveries.filterSituation-{authId}')] public string $filterSituation = '';
    #[Session(key: 'reports.requisition-deliveries.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'reports.requisition-deliveries.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'reports.requisition-deliveries.sortBy-{authId}')] public string $sortBy = 'employee';
    #[Session(key: 'reports.requisition-deliveries.sortDirection-{authId}')] public string $sortDirection = 'asc';

    public function mount(RequisitionWorkflow $workflow): void
    {
        Gate::authorize('viewAny', Requisition::class);
        $workflow->markUnsubmitted();

        // Primera visita: el último período con gestión iniciada (donde hay entregas que seguir) o el de trabajo.
        if ($this->periodId === null || ! Period::query()->whereKey($this->periodId)->exists()) {
            $this->periodId = Period::query()
                ->whereHas('requisitions', fn ($query) => $query->whereIn('status', RequisitionStatus::managed()))
                ->orderByDesc('starts_on')->value('id') ?? Period::active()?->id;
        }
    }

    /** @return array<int, string> */
    public function periodOptions(): array
    {
        return Period::query()->orderByDesc('starts_on')->pluck('name', 'id')->all();
    }

    #[Computed]
    public function period(): ?Period
    {
        return $this->periodId === null ? null : Period::query()->find($this->periodId);
    }

    /** Todas las filas del período, sin filtros. */
    #[Computed]
    public function allRows(): array
    {
        return $this->period === null ? [] : app(RequisitionDeliveryReport::class)->rows($this->period);
    }

    /** Filas con los filtros de columna y el orden aplicados (alimentan la tabla y el Excel). */
    #[Computed]
    public function rows(): array
    {
        $rows = array_values(array_filter($this->allRows, fn (array $row) => $this->matchesFilters($row)));
        $sortBy = in_array($this->sortBy, $this->sortableColumns(), true) ? $this->sortBy : 'employee';
        $direction = $this->sortDirection === 'desc' ? -1 : 1;

        usort($rows, function (array $a, array $b) use ($sortBy, $direction): int {
            // Vacíos siempre al final, en cualquier dirección.
            $emptyA = $a[$sortBy] === null || $a[$sortBy] === '';
            $emptyB = $b[$sortBy] === null || $b[$sortBy] === '';

            if ($emptyA !== $emptyB) {
                return $emptyA ? 1 : -1;
            }

            return ($a[$sortBy] <=> $b[$sortBy]) * $direction ?: $a['employee'] <=> $b['employee'];
        });

        return $rows;
    }

    #[Computed]
    public function paginator(): LengthAwarePaginator
    {
        $perPage = $this->resolvedPerPage();
        $page = max(1, min($this->getPage(), (int) ceil(max(1, count($this->rows)) / $perPage)));

        return new LengthAwarePaginator(array_slice($this->rows, ($page - 1) * $perPage, $perPage), count($this->rows), $perPage, $page,
            ['path' => route('supply-periods.delivery-report'), 'pageName' => 'page']);
    }

    /** Cantidad de filas por situación (con los demás filtros aplicados) para las tarjetas de resumen. */
    #[Computed]
    public function situationCounts(): array
    {
        $rows = array_filter($this->allRows, fn (array $row) => $this->matchesFilters($row, except: 'situation'));

        return array_count_values(array_column($rows, 'situation'));
    }

    public function filterBySituation(string $situation): void
    {
        $this->filterSituation = $this->filterSituation === $situation ? '' : $situation;
        $this->resetPage();
    }

    public function updatedPeriodId(): void
    {
        $this->resetPage();
    }

    /** Texto: contiene (sin tildes ni mayúsculas). Select: igual. Empleado busca también por cédula. */
    private function matchesFilters(array $row, ?string $except = null): bool
    {
        foreach ($this->columns() as $column => $meta) {
            $value = ($meta['filter'] ?? null) ? $this->{$meta['filter']} : '';

            if ($value === '' || $column === $except) {
                continue;
            }

            if (($meta['type'] ?? 'text') === 'select') {
                if ((string) $row[$column] !== $value) {
                    return false;
                }

                continue;
            }

            $haystack = $column === 'employee' ? $row['employee'].' '.$row['identification'] : (string) $row[$column];

            if (! str_contains(str($haystack)->ascii()->lower()->value(), str($value)->ascii()->lower()->value())) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> valores presentes en el período para un select */
    private function optionsFor(string $column): array
    {
        $values = array_unique(array_filter(array_column($this->allRows, $column)));
        sort($values);

        return array_combine($values, $values) ?: [];
    }

    public function export(): BinaryFileResponse
    {
        Gate::authorize('viewAny', Requisition::class);
        $period = $this->period ?? abort(404);

        $headings = ['Empleado', 'Cédula', 'Cargo', 'Proceso', 'C.U.', 'Categoría', 'Requisición', 'Tipo', 'Estado de la requisición',
            'Situación', 'Pedido', 'Aprobado', 'Entregado', 'Pendiente', 'No entregado', 'Entregas', 'Última entrega',
            'Sin confirmar desde', 'Días hábiles sin confirmar', 'Recibido', 'Recibido por', 'Novedad'];
        $rows = array_map(fn (array $row) => [
            $row['employee'], $row['identification'], $row['position'], $row['process'], $row['service_point'], $row['category'],
            $row['number'], $row['type'], $row['requisition_status'], $row['situation_label'], $row['requested'], $row['approved'],
            $row['delivered'], $row['pending'], $row['not_delivered'], $row['deliveries'], $row['last_delivery'],
            $row['unconfirmed_since'], $row['unconfirmed_days'], $row['received'], $row['received_by'], $row['issue'],
        ], $this->rows);

        return Excel::download(new ReportSheet('Entregas', "Entregas de requisiciones · {$period->name}", $headings, $rows),
            'entregas-requisiciones-'.str($period->name)->slug().'.xlsx');
    }

    protected function columns(): array
    {
        return [
            'employee' => ['label' => 'Empleado', 'width' => 'lg', 'filter' => 'filterEmployee', 'hideable' => false],
            'position' => ['label' => 'Cargo', 'width' => 'md', 'filter' => 'filterPosition'],
            'process' => ['label' => 'Proceso', 'filter' => 'filterProcess', 'type' => 'select', 'options' => $this->optionsFor('process')],
            'service_point' => ['label' => 'C.U.', 'width' => 'md', 'filter' => 'filterServicePoint', 'type' => 'select', 'options' => $this->optionsFor('service_point')],
            'category' => ['label' => 'Categoría', 'filter' => 'filterCategory', 'type' => 'select', 'options' => Article::categoryOptions()],
            'number' => ['label' => 'Requisición', 'filter' => 'filterNumber'],
            'type' => ['label' => 'Tipo', 'filter' => 'filterType', 'type' => 'select', 'options' => collect(RequisitionType::cases())->mapWithKeys(fn ($type) => [$type->label() => $type->label()])->all()],
            'situation' => ['label' => 'Situación', 'filter' => 'filterSituation', 'type' => 'select', 'options' => RequisitionDeliverySituation::options(), 'hideable' => false],
            'approved' => ['label' => 'Aprobado', 'filter' => null],
            'delivered' => ['label' => 'Entregado', 'filter' => null],
            'pending' => ['label' => 'Pendiente', 'filter' => null],
            'not_delivered' => ['label' => 'No entregado', 'filter' => null],
            'deliveries' => ['label' => 'Entregas', 'filter' => null],
            'unconfirmed_days' => ['label' => 'Sin confirmar', 'filter' => null],
            'received' => ['label' => 'Recibido', 'filter' => null],
            'issue' => ['label' => 'Novedad', 'width' => 'md', 'filter' => null],
        ];
    }
};
?>

@php $paginator = $this->paginator; $counts = $this->situationCounts; $alertDays = app(\Modules\Administrative\App\Settings\AdministrativeSettings::class)->receipt_alert_business_days; @endphp
<div>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h4 class="card-title mb-0">Entregas de requisiciones por período</h4>
                <p class="text-muted small mb-0">Requisiciones del período: a quién ya se le envió, quién no ha confirmado el recibido y qué falta por entregar.</p>
            </div>
            <div style="min-width: 14rem">
                <x-forms.select name="periodId" id="report-period" label="Período" :options="$this->periodOptions()" model-modifier="live" />
            </div>
        </div>

        <div class="card-body">
            @if ($this->period === null)
                <p class="text-muted text-center py-5 mb-0">No hay períodos creados.</p>
            @else
                <div class="report-situations mb-3" id="report-situations" role="group" aria-label="Filtrar por situación">
                    @foreach (\Modules\Administrative\App\Enums\RequisitionDeliverySituation::cases() as $situation)
                        <button type="button" wire:click="filterBySituation('{{ $situation->value }}')" wire:key="situation-{{ $situation->value }}"
                                id="report-situation-{{ $situation->value }}" aria-pressed="{{ $filterSituation === $situation->value ? 'true' : 'false' }}"
                                @class(['report-situation', 'is-active' => $filterSituation === $situation->value,
                                    'is-alert' => $situation === \Modules\Administrative\App\Enums\RequisitionDeliverySituation::Unconfirmed && ($counts[$situation->value] ?? 0) > 0])>
                            <span class="report-situation-icon badge {{ $situation->badgeClass() }}"><i class="bi {{ $situation->icon() }}" aria-hidden="true"></i></span>
                            <span class="report-situation-count">{{ number_format($counts[$situation->value] ?? 0) }}</span>
                            <span class="report-situation-label">{{ $situation->label() }}</span>
                        </button>
                    @endforeach
                </div>

                <x-data-table :paginator="$paginator" :per-page-options="$this->perPageOptions()" :columns="$this->columns()"
                              :hidden-columns="$this->activeHiddenColumns()" :leading-columns="0">
                    <x-slot:toolbar-left>
                        <span class="small text-body-secondary">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            "Sin confirmar" cuenta días hábiles desde la entrega; en rojo desde {{ $alertDays }} (Parámetros del proceso).
                        </span>
                    </x-slot:toolbar-left>
                    <x-slot:toolbar-right>
                        <div class="table-actions-group">
                            <x-tooltip text="Limpiar filtros">
                                <button type="button" class="btn btn-sm btn-outline-secondary btn-table-icon" wire:click="resetFilters" id="report-reset" aria-label="Limpiar filtros">
                                    <i class="bi bi-eraser"></i>
                                </button>
                            </x-tooltip>
                            <x-tooltip text="Exportar a Excel (con los filtros aplicados)">
                                <button type="button" class="btn btn-sm btn-outline-success btn-table-icon" wire:click="export" id="report-export" aria-label="Exportar a Excel">
                                    <i class="bi bi-file-earmark-excel"></i>
                                </button>
                            </x-tooltip>
                        </div>
                    </x-slot:toolbar-right>

                    <x-slot:head>
                        <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection" />
                    </x-slot:head>

                    <x-slot:filters>
                        <x-table.filters :columns="$this->columns()" :with-selection="false" />
                    </x-slot:filters>

                    @forelse ($paginator->items() as $row)
                        <tr wire:key="report-row-{{ $row['key'] }}">
                            <td>{{ $row['employee'] }}<div class="small text-body-secondary">{{ $row['identification'] }}</div></td>
                            <td>{{ $row['position'] }}</td>
                            <td class="text-nowrap">{{ $row['process'] }}</td>
                            <td>{{ $row['service_point'] }}</td>
                            <td class="text-nowrap">{{ $row['category'] }}</td>
                            <td class="text-nowrap">
                                <a href="{{ route('my-requisitions.show', $row['requisition_id']) }}" wire:navigate>{{ $row['number'] }}</a>
                                <div><span class="badge {{ $row['requisition_status_class'] }}">{{ $row['requisition_status'] }}</span></div>
                            </td>
                            <td class="text-nowrap">{{ $row['type'] }}</td>
                            <td><span class="badge {{ $row['situation_class'] }}">{{ $row['situation_label'] }}</span></td>
                            <td class="text-end">{{ $row['approved'] ?? '—' }}</td>
                            <td class="text-end">{{ $row['delivered'] ?? '—' }}</td>
                            <td @class(['text-end', 'fw-bold' => ($row['pending'] ?? 0) > 0])>{{ $row['pending'] ?? '—' }}</td>
                            <td class="text-end">{{ $row['not_delivered'] ?? '—' }}</td>
                            <td class="text-nowrap">
                                {{ $row['deliveries'] }}
                                @if ($row['last_delivery'])<div class="small text-body-secondary">Última {{ $row['last_delivery'] }}</div>@endif
                            </td>
                            <td class="text-nowrap" data-overdue="{{ $row['overdue'] ? 'yes' : 'no' }}">
                                @if ($row['unconfirmed_days'] !== null)
                                    <span @class(['fw-bold', 'text-danger' => $row['overdue'], 'text-warning-emphasis' => ! $row['overdue']])>
                                        {{ $row['unconfirmed_days'] }} día(s)
                                    </span>
                                    <div class="small text-body-secondary">desde {{ $row['unconfirmed_since'] }}</div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                @if ($row['received'])
                                    {{ $row['received'] }}<div class="small text-body-secondary">{{ $row['received_by'] }}</div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>{{ $row['issue'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($this->columns()) }}" class="text-center text-muted py-4">
                            {{ $this->allRows === [] ? 'No hay requisiciones en este período.' : 'Ninguna requisición coincide con los filtros.' }}
                        </td></tr>
                    @endforelse
                </x-data-table>
            @endif
        </div>
    </div>
</div>

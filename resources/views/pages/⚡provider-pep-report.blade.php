<?php

use App\Enums\ProviderScope;
use App\Exports\ReportWorkbook;
use App\Livewire\Concerns\FiltersArrayRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Models\ProviderLinkage;
use App\Support\Reports\ProviderPepReport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Administrative\App\Exports\ReportSheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reportes → Proveedores → Terceros PEP (2026-12-14): proveedores PEP y personas PEP relacionadas con ellos, una fila
 * por persona (App\Support\Reports\ProviderPepReport). Permiso: ProviderLinkagePolicy::viewPepReport; cada usuario ve
 * los proveedores de los procesos donde puede ver datos sensibles (el oficial de cumplimiento, de todos).
 */
new #[Layout('layouts.app')] #[Title('Terceros PEP')] class extends Component
{
    use FiltersArrayRows, HasAuthScopedSession, HasColumnFilters, HasColumnVisibility, HasSortableColumns, WithPagination;

    /** @var array<string, string> */
    #[Session(key: 'reports.provider-pep.filters-{authId}')]
    public array $filters = [];

    #[Session(key: 'reports.provider-pep.perPage-{authId}')]
    public int $perPage = 25;

    /** @var list<string> */
    #[Session(key: 'reports.provider-pep.hiddenColumns-{authId}')]
    public array $hiddenColumns = [];

    #[Session(key: 'reports.provider-pep.sortBy-{authId}')]
    public string $sortBy = 'provider_name';

    #[Session(key: 'reports.provider-pep.sortDirection-{authId}')]
    public string $sortDirection = 'asc';

    public function mount(): void
    {
        Gate::authorize('viewPepReport', ProviderLinkage::class);
    }

    /**
     * Procesos cuyos proveedores puede consultar el usuario en este reporte.
     *
     * @return list<ProviderScope>
     */
    #[Computed]
    public function scopes(): array
    {
        return array_values(array_filter(ProviderScope::cases(),
            fn (ProviderScope $scope): bool => Gate::allows('viewSensitiveReport', [ProviderLinkage::class, $scope])));
    }

    /** @return list<array<string, mixed>> */
    #[Computed]
    public function reportRows(): array
    {
        return app(ProviderPepReport::class)->rows($this->scopes);
    }

    protected function allReportRows(): array
    {
        return $this->reportRows;
    }

    protected function defaultSortKey(): string
    {
        return 'provider_name';
    }

    #[Computed]
    public function paginator(): LengthAwarePaginator
    {
        return $this->paginateReportRows($this->filteredReportRows(), route('provider-reports.pep'));
    }

    /** Cantidad de personas por tipo en todo el reporte (tarjetas de resumen, sin filtros). */
    #[Computed]
    public function typeCounts(): array
    {
        return array_count_values(array_column($this->reportRows, 'type'));
    }

    public function filterByType(string $type): void
    {
        $this->filters['type'] = ($this->filters['type'] ?? '') === $type ? '' : $type;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->filters = [];
        $this->resetPage();
    }

    public function export(): BinaryFileResponse
    {
        Gate::authorize('viewPepReport', ProviderLinkage::class);
        $columns = $this->columns();

        return Excel::download(new ReportWorkbook([
            new ReportSheet('Terceros PEP', 'Terceros PEP · '.now()->format('Y-m-d'), array_values(array_column($columns, 'label')),
                array_map(fn (array $row): array => array_map(fn (string $key): mixed => $row[$key] ?? null, array_keys($columns)), $this->filteredReportRows())),
        ]), 'terceros-pep-'.now()->format('Y-m-d_His').'.xlsx');
    }

    protected function columns(): array
    {
        return [
            'type' => ['label' => 'Tipo', 'filter' => 'filters.type', 'type' => 'select', 'options' => $this->rowOptions('type'), 'hideable' => false],
            'person' => ['label' => 'Persona', 'width' => 'lg', 'filter' => 'filters.person', 'search' => ['person_identification'], 'hideable' => false],
            'person_identification' => ['label' => 'Documento', 'filter' => 'filters.person_identification'],
            'relationship' => ['label' => 'Relación', 'filter' => 'filters.relationship'],
            'public_office' => ['label' => 'Cargo público', 'width' => 'lg', 'filter' => 'filters.public_office'],
            'starts_on' => ['label' => 'Inicio del cargo', 'filter' => null],
            'ends_on' => ['label' => 'Fin del cargo', 'filter' => null],
            'pep_until' => ['label' => 'PEP hasta', 'filter' => 'filters.pep_until'],
            'pep_type' => ['label' => 'Tipo de PEP', 'filter' => 'filters.pep_type', 'type' => 'select', 'options' => $this->rowOptions('pep_type')],
            'provider_name' => ['label' => 'Proveedor', 'width' => 'xl', 'filter' => 'filters.provider_name', 'search' => ['provider_identification']],
            'provider_identification' => ['label' => 'NIT / documento', 'filter' => 'filters.provider_identification'],
            'person_type' => ['label' => 'Persona', 'filter' => 'filters.person_type', 'type' => 'select', 'options' => $this->rowOptions('person_type')],
            'processes' => ['label' => 'Procesos', 'filter' => 'filters.processes', 'type' => 'select', 'options' => $this->rowOptions('processes')],
            'form' => ['label' => 'FO-300-01', 'width' => 'md', 'filter' => 'filters.form'],
            'risk' => ['label' => 'Riesgo', 'filter' => 'filters.risk', 'type' => 'select', 'options' => $this->rowOptions('risk')],
            'compliance' => ['label' => 'Oficial de cumplimiento', 'width' => 'lg', 'filter' => 'filters.compliance'],
        ];
    }
};
?>

@php $paginator = $this->paginator; $columns = $this->columns(); $counts = $this->typeCounts; @endphp
<div>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Terceros PEP</h4>
            <p class="text-muted small mb-0">
                Personas expuestas políticamente en el FO-300-01 de los proveedores
                ({{ collect($this->scopes)->map(fn ($scope) => mb_strtolower($scope->label()))->join(' y ') }}): el proveedor o su
                representante, las personas PEP con las que se relaciona y los familiares PEP. Se toma el formato en trámite o, si no hay, el vigente o el último aprobado.
            </p>
        </div>

        <div class="card-body">
            <div class="report-situations mb-3" id="pep-report-types" role="group" aria-label="Filtrar por tipo">
                @foreach (['Proveedor PEP' => 'bi-person-badge', 'Administra recursos públicos' => 'bi-bank', 'Relacionado con PEP' => 'bi-diagram-3', 'Familiar PEP' => 'bi-people'] as $type => $icon)
                    <button type="button" wire:click="filterByType(@js($type))" wire:key="pep-type-{{ $loop->index }}"
                            aria-pressed="{{ ($filters['type'] ?? '') === $type ? 'true' : 'false' }}"
                            @class(['report-situation', 'is-active' => ($filters['type'] ?? '') === $type])>
                        <span class="report-situation-icon badge bg-dark"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
                        <span class="report-situation-count">{{ number_format($counts[$type] ?? 0) }}</span>
                        <span class="report-situation-label">{{ $type }}</span>
                    </button>
                @endforeach
            </div>

            <x-data-table :paginator="$paginator" :per-page-options="$this->perPageOptions()" :columns="$columns"
                          :hidden-columns="$this->activeHiddenColumns()" :leading-columns="0">
                <x-slot:toolbar-left>
                    <span class="small text-body-secondary" id="pep-report-total">
                        <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                        {{ number_format($paginator->total()) }} de {{ number_format(count($this->reportRows)) }} persona(s) · Datos sensibles (Ley 1581): no compartas el archivo.
                    </span>
                </x-slot:toolbar-left>
                <x-slot:toolbar-right>
                    <div class="table-actions-group">
                        <x-tooltip text="Limpiar filtros">
                            <button type="button" class="btn btn-sm btn-outline-secondary btn-table-icon" wire:click="resetFilters" id="pep-report-reset" aria-label="Limpiar filtros">
                                <i class="bi bi-eraser"></i>
                            </button>
                        </x-tooltip>
                        <x-tooltip text="Exportar a Excel (con los filtros aplicados)">
                            <button type="button" class="btn btn-sm btn-outline-success btn-table-icon" wire:click="export" id="pep-report-export" aria-label="Exportar a Excel">
                                <i class="bi bi-file-earmark-excel"></i>
                            </button>
                        </x-tooltip>
                    </div>
                </x-slot:toolbar-right>

                <x-slot:head>
                    <x-table.head :columns="$columns" :sort-by="$sortBy" :sort-direction="$sortDirection" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$columns" :with-selection="false" />
                </x-slot:filters>

                @forelse ($paginator->items() as $row)
                    <tr wire:key="pep-report-{{ $row['key'] }}">
                        @foreach ($columns as $key => $meta)
                            @if ($key === 'type')
                                <td class="text-nowrap"><span class="badge bg-dark">{{ $row['type'] }}</span></td>
                            @elseif ($key === 'provider_name' && $row['show_route'])
                                <td><a href="{{ route($row['show_route'], $row['linkage_id']) }}" wire:navigate class="fw-semibold">{{ $row['provider_name'] }}</a></td>
                            @elseif ($key === 'compliance')
                                <td @class(['text-warning-emphasis fw-semibold' => $row['compliance'] === 'Sin visto bueno'])>{{ $row['compliance'] }}</td>
                            @else
                                <td>{{ $row[$key] ?? '' }}</td>
                            @endif
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($columns) }}" class="text-center text-muted py-4">
                        {{ $this->reportRows === [] ? 'No hay terceros PEP en los proveedores.' : 'Ningún tercero coincide con los filtros.' }}
                    </td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>
</div>

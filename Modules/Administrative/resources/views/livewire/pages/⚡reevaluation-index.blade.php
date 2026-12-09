<?php

use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasBulkRowActions;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Models\ProviderLinkage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Actions\ReevaluationWorkflow;
use Modules\Administrative\App\Enums\ReevaluationResult;
use Modules\Administrative\App\Enums\ReevaluationStatus;
use Modules\Administrative\App\Models\Reevaluation;

/**
 * Administrativo → Evaluación de proveedores → Reevaluaciones (FO-400-38, decisiones del 2026-12-04): una por
 * proveedor administrativo activo de impacto Alto y año. Muestra los pendientes del año y crea la reevaluación en
 * Borrador, que se califica en su detalle. El resultado solo informa.
 */
new #[Layout('layouts.app')] #[Title('Reevaluaciones')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasBulkRowActions, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'provider-reevaluations.index.filterYear-{authId}')] public string $filterYear = '';
    #[Session(key: 'provider-reevaluations.index.filterProvider-{authId}')] public string $filterProvider = '';
    #[Session(key: 'provider-reevaluations.index.filterSupply-{authId}')] public string $filterSupply = '';
    #[Session(key: 'provider-reevaluations.index.filterResult-{authId}')] public string $filterResult = '';
    #[Session(key: 'provider-reevaluations.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'provider-reevaluations.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'provider-reevaluations.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'provider-reevaluations.index.sortBy-{authId}')] public string $sortBy = 'year';
    #[Session(key: 'provider-reevaluations.index.sortDirection-{authId}')] public string $sortDirection = 'desc';

    // Modal "Nueva reevaluación".
    public bool $showCreate = false;

    public int|string|null $linkageId = null;

    public string $evaluatedOn = '';

    protected function rowModelClass(): string { return Reevaluation::class; }
    protected function computedRowsProperty(): string { return 'reevaluations'; }

    public function mount(): void
    {
        Gate::authorize('viewAny', Reevaluation::class);
    }

    /** Listado y exportación (incluidos los eliminados), unido con el proveedor para filtrar y ordenar por su nombre. */
    protected function baseQuery(): Builder
    {
        $query = Reevaluation::query()->withTrashed()
            ->join('provider_linkages', 'provider_linkages.id', '=', 'administrative_reevaluations.provider_linkage_id')
            ->join('providers', 'providers.id', '=', 'provider_linkages.provider_id')
            ->select('administrative_reevaluations.*')
            ->with('linkage.provider:id,name,identification');

        return $this->applyColumnFilters($query);
    }

    #[Computed]
    public function reevaluations(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->orderBy('providers.name')->paginate($this->resolvedPerPage());
    }

    /**
     * Proveedores de impacto alto sin reevaluación FINALIZADA del año en curso (los que tienen Borrador siguen en el
     * aviso, marcados "En borrador").
     *
     * @return Collection<int, ProviderLinkage>
     */
    #[Computed]
    public function pending(): Collection
    {
        return Reevaluation::pendingLinkages((int) now()->year, includeDrafts: true);
    }

    /**
     * Proveedores que se pueden elegir en el modal: los pendientes del año de la fecha elegida.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function linkageOptions(): array
    {
        $year = $this->evaluatedOn !== '' ? (int) substr($this->evaluatedOn, 0, 4) : (int) now()->year;

        return Reevaluation::pendingLinkages($year)
            ->mapWithKeys(fn (ProviderLinkage $linkage) => [$linkage->id => "{$linkage->provider->name} · {$linkage->evaluationCriterion?->description}"])
            ->all();
    }

    #[On('open-reevaluation-create')]
    public function openCreate(?int $linkageId = null): void
    {
        Gate::authorize('create', Reevaluation::class);
        $this->resetErrorBag();
        $this->evaluatedOn = today()->toDateString();
        $this->linkageId = $linkageId;
        $this->showCreate = true;
    }

    public function updatedEvaluatedOn(): void
    {
        unset($this->linkageOptions);
    }

    public function create(ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('create', Reevaluation::class);
        $this->validate(
            ['linkageId' => ['required', 'integer'], 'evaluatedOn' => ['required', 'date', 'before_or_equal:today']],
            [],
            ['linkageId' => 'proveedor', 'evaluatedOn' => 'fecha de la reevaluación'],
        );

        try {
            $reevaluation = $workflow->create(ProviderLinkage::findOrFail((int) $this->linkageId), $this->evaluatedOn);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field === 'evaluated_on' ? 'evaluatedOn' : 'linkageId', $messages[0]);
            }

            return;
        }

        $this->showCreate = false;
        $this->toastSuccess('Reevaluación creada en Borrador: califica los criterios.');
        $this->redirectRoute('provider-reevaluations.show', ['reevaluation' => $reevaluation->id], navigate: true);
    }

    /** Filtro de la columna Proveedor: nombre o NIT. */
    public function filterByProvider(Builder $query, string $value): void
    {
        $query->where(fn (Builder $inner) => $inner->where('providers.name', 'like', "%{$value}%")->orWhere('providers.identification', 'like', "{$value}%"));
    }

    protected function sortableColumns(): array
    {
        return ['year', 'providers.name', 'supply_description', 'evaluated_on', 'score', 'result', 'administrative_reevaluations.status'];
    }

    protected function exportFileName(): string { return 'reevaluaciones-proveedores'; }

    protected function exportHeadings(): array
    {
        return ['Año', 'Proveedor', 'NIT', 'B/S que provee', 'Fecha', 'Calificación', 'Resultado', 'Estado', 'Criterios condicionados', 'Observaciones', 'Eliminada'];
    }

    /** @param Reevaluation $row */
    protected function exportRow(Model $row): array
    {
        return [
            $row->year, $row->linkage->provider->name, $row->linkage->provider->identification, $row->supply_description,
            $row->evaluated_on->format('Y-m-d'), $row->score === null ? null : (float) $row->score, $row->result?->label(), $row->status->label(),
            $row->conditions, $row->observations, $row->trashed() ? 'Sí' : 'No',
        ];
    }

    protected function columns(): array
    {
        return [
            'year' => ['label' => 'Año', 'filter' => 'filterYear'],
            'providers.name' => ['label' => 'Proveedor', 'width' => 'xl', 'filter' => 'filterProvider', 'query' => 'filterByProvider', 'hideable' => false],
            'supply_description' => ['label' => 'B/S que provee', 'width' => 'lg', 'filter' => 'filterSupply'],
            'evaluated_on' => ['label' => 'Fecha', 'filter' => null],
            'score' => ['label' => 'Calificación', 'filter' => null],
            'result' => ['label' => 'Resultado', 'filter' => 'filterResult', 'type' => 'select', 'options' => ReevaluationResult::options()],
            'administrative_reevaluations.status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => ReevaluationStatus::options()],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Reevaluaciones</h4>
            <p class="text-muted small mb-0">FO-400-38 · Una por año a cada proveedor administrativo activo con criterio de impacto alto. El resultado solo informa.</p>
        </div>

        <div class="card-body">
            @if ($this->pending->isNotEmpty())
                <div class="alert alert-warning py-2" id="reevaluations-pending" x-data="{ open: false }">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <i class="bi bi-clipboard-check" aria-hidden="true"></i>
                        <span class="me-auto">
                            <strong>{{ $this->pending->count() }}</strong> proveedor(es) de impacto alto sin reevaluación finalizada de {{ now()->year }}.
                        </span>
                        <button type="button" class="btn btn-sm btn-outline-dark" x-on:click="open = ! open">
                            <span x-text="open ? 'Ocultar' : 'Ver pendientes'">Ver pendientes</span>
                        </button>
                    </div>
                    <ul class="list-unstyled mb-0 mt-2" x-show="open" x-cloak>
                        @foreach ($this->pending as $linkage)
                            <li class="d-flex flex-wrap align-items-center gap-2 border-top py-1" wire:key="pending-{{ $linkage->id }}">
                                <span class="me-auto">
                                    <strong>{{ $linkage->provider->name }}</strong> · {{ $linkage->provider->identification }}
                                    <small class="d-block text-body-secondary">{{ $linkage->evaluationCriterion?->description }}</small>
                                </span>
                                @if ($linkage->getAttribute('draft_reevaluation_id'))
                                    <span class="badge bg-secondary">En borrador</span>
                                    <a href="{{ route('provider-reevaluations.show', $linkage->getAttribute('draft_reevaluation_id')) }}" wire:navigate
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-pencil-square" aria-hidden="true"></i> Continuar
                                    </a>
                                @elsecan('create', \Modules\Administrative\App\Models\Reevaluation::class)
                                    <button type="button" class="btn btn-sm btn-primary" wire:click="openCreate({{ $linkage->id }})">
                                        <i class="bi bi-clipboard-plus" aria-hidden="true"></i> Reevaluar
                                    </button>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-data-table :paginator="$this->reevaluations" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="provider-reevaluations" :model-class="Reevaluation::class" :selected="$selected"
                                     :single-active="false" :selected-count="$this->selectedCount()"
                                     create-event="open-reevaluation-create" :toggle="false">
                        @if (count($selected) === 1)
                            <a href="{{ route('provider-reevaluations.show', $selected[0]) }}" wire:navigate class="btn btn-table-icon btn-outline-primary"
                               aria-label="Ver detalle">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                                <x-tooltip>Ver detalle</x-tooltip>
                            </a>
                        @endif
                    </x-table.actions>
                </x-slot:toolbar-right>

                <x-slot:before-table>
                    <x-table.selection-banner :page-ids="$this->reevaluations->pluck('id')->all()" :selected="$selected" :all-matching="$selectAllMatching"
                                              :matching-count="$this->matchingSelectionCount($this->reevaluations->pluck('id')->all())" />
                </x-slot:before-table>

                <x-slot:head>
                    <x-table.head :columns="$this->columns()" :sort-by="$sortBy" :sort-direction="$sortDirection"
                                  :page-ids="$this->reevaluations->pluck('id')->all()" :selected="$selected" />
                </x-slot:head>

                <x-slot:filters>
                    <x-table.filters :columns="$this->columns()" />
                </x-slot:filters>

                @forelse ($this->reevaluations as $reevaluation)
                    <tr wire:key="reevaluation-{{ $reevaluation->id }}" class="{{ $this->rowStatusClass($reevaluation) }}">
                        <x-table.row-checkbox :id="$reevaluation->id" :selected="$selected" />
                        <td class="text-nowrap">{{ $reevaluation->year }} @if ($reevaluation->trashed())<span class="badge bg-danger ms-1">Elim</span>@endif</td>
                        <td>
                            <a href="{{ route('provider-reevaluations.show', $reevaluation) }}" wire:navigate class="fw-semibold">{{ $reevaluation->linkage->provider->name }}</a>
                        </td>
                        <td>{{ $reevaluation->supply_description }}</td>
                        <td class="text-nowrap">{{ $reevaluation->evaluated_on->format('Y/m/d') }}</td>
                        <td class="text-end fw-semibold">{{ $reevaluation->scoreLabel() ?? '-' }}</td>
                        <td>@if ($reevaluation->result)<span class="badge {{ $reevaluation->result->badgeClass() }}">{{ $reevaluation->result->label() }}</span>@else - @endif</td>
                        <td><span class="badge {{ $reevaluation->status->badgeClass() }}">{{ $reevaluation->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">Sin resultados</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <x-modal wire-model="showCreate" title="Nueva reevaluación" subtitle="FO-400-38 · Proveedores de impacto alto" icon="bi-clipboard-plus" size="lg">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <x-forms.input name="evaluatedOn" id="reevaluation-date" label="Fecha de la reevaluación" type="date" required model-modifier="live"
                                   hint="Define el año evaluado." />
                </div>
                <div class="col-md-8">
                    <x-forms.searchable-select name="linkageId" id="reevaluation-provider" label="Proveedor" required
                                               :options="$this->linkageOptions" placeholder="Seleccione…"
                                               hint="Solo los de impacto alto sin reevaluación de ese año." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="create" submit-label="Crear" target="create" />
        </x-slot:footer>
    </x-modal>
</div>

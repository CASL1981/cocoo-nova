<?php

use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasRowSelection;
use App\Livewire\Concerns\HasSortableColumns;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Actions\RequisitionReview;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Support\RequisitionReviewRules;

/**
 * Administrativo → Revisar requisiciones: bandeja del director (o de su reemplazo vigente) con las requisiciones
 * enviadas de los procesos que revisa, ordenadas por empleado. Sin permiso de Spatie: RequisitionPolicy::reviewAny.
 * Cada requisición se revisa una por una en su detalle (sin aprobación masiva).
 */
new #[Layout('layouts.app')] #[Title('Revisar requisiciones')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasRowSelection, HasColumnVisibility, HasColumnFilters;

    #[Session(key: 'requisition-reviews.index.filterPeriod-{authId}')] public string $filterPeriod = '';
    #[Session(key: 'requisition-reviews.index.filterEmployee-{authId}')] public string $filterEmployee = '';
    #[Session(key: 'requisition-reviews.index.filterCategory-{authId}')] public string $filterCategory = '';
    #[Session(key: 'requisition-reviews.index.filterType-{authId}')] public string $filterType = '';
    #[Session(key: 'requisition-reviews.index.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'requisition-reviews.index.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'requisition-reviews.index.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    // Claves "order" (antes sortBy/sortDirection) para que el nuevo orden por defecto aplique también a quien ya
    // tenía guardado el orden por empleado en su sesión.
    #[Session(key: 'requisition-reviews.index.orderBy-{authId}')] public string $sortBy = 'id';
    #[Session(key: 'requisition-reviews.index.orderDirection-{authId}')] public string $sortDirection = 'desc';

    public function mount(RequisitionWorkflow $workflow, RequisitionReview $review): void
    {
        Gate::authorize('reviewAny', Requisition::class);
        $workflow->markUnsubmitted();
        $review->notifyExpired();

        // Primera visita: período vigente y solo las pendientes de revisión.
        if (! session()->has("requisition-reviews.index.filterStatus-{$this->authId}")) {
            $this->filterPeriod = (string) (Period::active()?->id ?? '');
            $this->filterStatus = RequisitionStatus::Submitted->value;
        }
    }

    /** Requisiciones de los procesos que revisa el usuario, sin las suyas. */
    protected function baseQuery(): Builder
    {
        $processIds = app(RequisitionReviewRules::class)->reviewableProcessIds(auth()->user());

        return $this->applyColumnFilters(Requisition::query()
            ->whereIn('review_process_id', $processIds)
            ->where('user_id', '!=', auth()->id())
            ->whereIn('status', RequisitionStatus::reviewQueue())
            ->with(['period:id,name', 'user:id,name,lastname', 'process:id,name', 'servicePoint:id,code'])
            ->withCount('items'));
    }

    #[Computed]
    public function requisitions(): LengthAwarePaginator
    {
        return $this->applySort($this->baseQuery())->paginate($this->resolvedPerPage());
    }

    /**
     * Primero siempre las pendientes de revisión (Enviadas) y luego la columna elegida; por defecto el número de
     * mayor a menor. "Empleado" ordena por apellido para ver juntas las requisiciones de cada persona.
     */
    protected function applySort(Builder $query): Builder
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';
        $query->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [RequisitionStatus::Submitted->value]);

        if ($this->sortBy !== 'employee') {
            return $query->orderBy(in_array($this->sortBy, $this->sortableColumns(), true) ? $this->sortBy : 'id', $direction);
        }

        return $query->orderBy(User::query()->select('lastname')->whereColumn('users.id', 'administrative_requisitions.user_id'), $direction)
            ->orderBy('category')->orderByDesc('id');
    }

    public function filterByPeriod(Builder $query, string $value): void
    {
        $query->where('period_id', (int) $value);
    }

    public function filterByEmployee(Builder $query, string $value): void
    {
        $query->whereHas('user', fn (Builder $user) => $user->search($value));
    }

    protected function sortableColumns(): array
    {
        return ['id', 'employee', 'category', 'type', 'status', 'submitted_at', 'review_deadline_on'];
    }

    protected function columns(): array
    {
        return [
            'id' => ['label' => 'N°', 'filter' => null],
            'period' => ['label' => 'Período', 'filter' => 'filterPeriod', 'type' => 'select', 'query' => 'filterByPeriod',
                'options' => Period::query()->orderByDesc('starts_on')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all()],
            'employee' => ['label' => 'Empleado', 'width' => 'lg', 'filter' => 'filterEmployee', 'query' => 'filterByEmployee', 'hideable' => false],
            'category' => ['label' => 'Categoría', 'filter' => 'filterCategory', 'type' => 'select', 'options' => Article::categoryOptions()],
            'type' => ['label' => 'Tipo', 'filter' => 'filterType', 'type' => 'select', 'options' => RequisitionType::options()],
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => RequisitionStatus::optionsFor(RequisitionStatus::reviewQueue())],
            'submitted_at' => ['label' => 'Enviada', 'filter' => null],
            'review_deadline_on' => ['label' => 'Plazo', 'filter' => null],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Revisar requisiciones</h4>
            <p class="text-muted small mb-0">Requisiciones de tu proceso. Abre cada una para aprobarla, ajustar cantidades o rechazarla antes del plazo.</p>
        </div>
        <div class="card-body">
            <x-data-table :paginator="$this->requisitions" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="supply-periods" :model-class="Requisition::class" :selected="$selected" :selected-count="$this->selectedCount()"
                                     :toggle="false" :deletable="false" :restorable="false" :exportable="false" />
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
                    <tr wire:key="review-{{ $requisition->id }}">
                        <x-table.row-checkbox :id="$requisition->id" :selected="$selected" />
                        <td class="text-nowrap"><a href="{{ route('requisition-reviews.show', $requisition) }}" wire:navigate>{{ $requisition->number() }}</a></td>
                        <td class="text-nowrap">{{ $requisition->period?->name }}</td>
                        <td>
                            {{ $requisition->user?->fullName() }}
                            <div class="small text-body-secondary">{{ $requisition->process?->name }} · C.U. {{ $requisition->servicePoint?->code }}</div>
                        </td>
                        <td>{{ $requisition->category }}</td>
                        <td>{{ $requisition->type->label() }}</td>
                        <td><span class="badge {{ $requisition->status->badgeClass() }}">{{ $requisition->status->label() }}</span>
                            <span class="small text-body-secondary">{{ $requisition->getAttribute('items_count') }} art.</span></td>
                        <td class="text-nowrap">{{ $requisition->submitted_at?->format('d/m/Y H:i') }}</td>
                        <td class="text-nowrap">
                            {{ $requisition->review_deadline_on?->format('d/m/Y') }}
                            @if ($requisition->reviewExpired())
                                <span class="badge bg-warning text-dark">Vencido</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">No tienes requisiciones por revisar con estos filtros</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>
</div>

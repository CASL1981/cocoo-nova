<?php

use App\Enums\UserStatus;
use App\Livewire\Concerns\ExportsRows;
use App\Livewire\Concerns\HasAuthScopedSession;
use App\Livewire\Concerns\HasColumnFilters;
use App\Livewire\Concerns\HasColumnVisibility;
use App\Livewire\Concerns\HasRowSelection;
use App\Livewire\Concerns\HasSortableColumns;
use App\Livewire\Concerns\Notifies;
use App\Models\Process;
use App\Models\User;
use App\Support\BusinessDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Administrative\App\Actions\RequisitionReview;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Enums\PeriodStatus;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Enums\RequisitionType;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Models\ReviewExtension;
use Modules\Administrative\App\Settings\AdministrativeSettings;
use Modules\Administrative\App\Support\RequisitionReviewRules;

/**
 * Administrativo → Requisiciones: todas las requisiciones de los empleados (supply-periods-read). Desde aquí
 * Administrativa habilita una extraordinaria para un empleado, da prórrogas del plazo de revisión y aprueba tal
 * como se pidió una requisición con el plazo vencido (process), y abre el detalle para devolverla a borrador
 * (reverse).
 */
new #[Layout('layouts.app')] #[Title('Requisiciones')] class extends Component
{
    use WithPagination, HasAuthScopedSession, HasSortableColumns, HasRowSelection, HasColumnVisibility,
        HasColumnFilters, ExportsRows, Notifies;

    #[Session(key: 'supply-periods.requisitions.filterPeriod-{authId}')] public string $filterPeriod = '';
    #[Session(key: 'supply-periods.requisitions.filterEmployee-{authId}')] public string $filterEmployee = '';
    #[Session(key: 'supply-periods.requisitions.filterCategory-{authId}')] public string $filterCategory = '';
    #[Session(key: 'supply-periods.requisitions.filterType-{authId}')] public string $filterType = '';
    #[Session(key: 'supply-periods.requisitions.filterStatus-{authId}')] public string $filterStatus = '';
    #[Session(key: 'supply-periods.requisitions.filterReview-{authId}')] public string $filterReview = '';
    #[Session(key: 'supply-periods.requisitions.perPage-{authId}')] public int $perPage = 25;
    #[Session(key: 'supply-periods.requisitions.hiddenColumns-{authId}')] public array $hiddenColumns = [];
    #[Session(key: 'supply-periods.requisitions.sortBy-{authId}')] public string $sortBy = 'id';
    #[Session(key: 'supply-periods.requisitions.sortDirection-{authId}')] public string $sortDirection = 'desc';

    // Modal "Habilitar extraordinaria".
    public bool $showExtraordinary = false;

    public int|string|null $extraUserId = null;

    public int|string|null $extraPeriodId = null;

    public string $extraCategory = '';

    public string $extraJustification = '';

    // Modal "Prórroga de la revisión": por director (proceso revisor) y período, o solo la requisición elegida.
    public bool $showExtension = false;

    public int|string|null $extPeriodId = null;

    public int|string|null $extProcessId = null;

    #[Locked]
    public ?int $extRequisitionId = null;

    public bool $extOnlyRequisition = false;

    public string $extReason = '';

    public string $extEndsOn = '';

    public string $extObservations = '';

    // Modal "Aprobar tal como se pidió" (plazo vencido).
    public bool $showExpiryApproval = false;

    #[Locked]
    public ?int $expiryRequisitionId = null;

    public string $expiryReason = '';

    public string $expiryObservations = '';

    protected function rowModelClass(): string { return Requisition::class; }

    public function mount(RequisitionWorkflow $workflow, RequisitionReview $review): void
    {
        Gate::authorize('viewAny', Requisition::class);
        $workflow->markUnsubmitted();
        $review->notifyExpired();

        if (! session()->has("supply-periods.requisitions.filterPeriod-{$this->authId}") && ($current = Period::active()) !== null) {
            $this->filterPeriod = (string) $current->id;
        }
    }

    protected function baseQuery(): Builder
    {
        return $this->applyColumnFilters(Requisition::query()
            ->with(['period:id,name', 'user:id,name,lastname', 'process:id,name', 'servicePoint:id,code', 'reviewProcess:id,name', 'reviewer:id,name,lastname'])
            ->withCount('items'));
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

    public function filterByEmployee(Builder $query, string $value): void
    {
        $query->whereHas('user', fn (Builder $user) => $user->search($value));
    }

    /** Filtro "Revisión": pendientes dentro del plazo, plazo vencido o revisadas. */
    public function filterByReview(Builder $query, string $value): void
    {
        match ($value) {
            'pending' => $query->awaitingReview(),
            'expired' => $query->reviewExpired(),
            'reviewed' => $query->whereIn('status', [RequisitionStatus::Rejected, RequisitionStatus::Approved, RequisitionStatus::Adjusted, ...RequisitionStatus::managed()]),
            default => null,
        };
    }

    protected function sortableColumns(): array
    {
        return ['id', 'category', 'type', 'status', 'submitted_at', 'review_deadline_on'];
    }

    /** Única requisición seleccionada en la página (para prórroga puntual y aprobación por vencimiento). */
    private function singleSelected(): ?Requisition
    {
        return count($this->selected) === 1 && ! $this->selectAllMatching
            ? Requisition::query()->with('period')->find((int) $this->selected[0])
            : null;
    }

    // ---- Prórroga del plazo de revisión ----

    public function openExtension(): void
    {
        Gate::authorize('extendReview', Requisition::class);
        $this->reset('extProcessId', 'extRequisitionId', 'extOnlyRequisition', 'extReason', 'extObservations');
        $this->extPeriodId = $this->filterPeriod !== '' ? (int) $this->filterPeriod : Period::active()?->id;
        $this->extEndsOn = app(BusinessDays::class)->addBusinessDays(today(), max(1, app(AdministrativeSettings::class)->review_business_days))->toDateString();

        // Con una requisición enviada seleccionada se propone la prórroga solo para ella.
        $selected = $this->singleSelected();
        if ($selected !== null && $selected->status === RequisitionStatus::Submitted && $selected->review_process_id !== null) {
            $this->extPeriodId = $selected->period_id;
            $this->extProcessId = $selected->review_process_id;
            $this->extRequisitionId = $selected->id;
            $this->extOnlyRequisition = true;
        }

        $this->resetErrorBag();
        $this->showExtension = true;
    }

    public function grantExtension(RequisitionReview $review): void
    {
        Gate::authorize('extendReview', Requisition::class);

        $data = $this->validate([
            'extPeriodId' => ['required', 'integer'],
            'extProcessId' => ['required', 'integer'],
            'extReason' => ['required', 'string'],
            'extEndsOn' => ['required', 'date'],
            'extObservations' => ['required', 'string', 'max:1000'],
        ], [], ['extPeriodId' => 'período', 'extProcessId' => 'director (proceso)', 'extReason' => 'novedad', 'extEndsOn' => 'nueva fecha límite', 'extObservations' => 'observación']);

        $process = RequisitionReviewRules::activeProcess((int) $data['extProcessId']);
        if ($process === null) {
            $this->addError('extProcessId', 'El proceso no existe o está inactivo.');

            return;
        }

        $requisition = $this->extOnlyRequisition && $this->extRequisitionId !== null ? Requisition::query()->find($this->extRequisitionId) : null;

        try {
            $covered = $review->extend(Period::query()->findOrFail($data['extPeriodId']), $process, $requisition, $data['extReason'],
                $data['extObservations'], CarbonImmutable::parse($data['extEndsOn']));
        } catch (ValidationException $e) {
            $fields = ['reason' => 'extReason', 'observations' => 'extObservations', 'ends_on' => 'extEndsOn', 'period' => 'extPeriodId', 'requisition' => 'extProcessId'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($fields[$field] ?? 'extProcessId', $messages[0]);
            }

            return;
        }

        $this->showExtension = false;
        unset($this->requisitions);
        $this->toastSuccess("Prórroga registrada para {$covered->count()} requisición(es): el director ya puede revisarlas.");
    }

    // ---- Aprobar tal como se pidió (plazo vencido) ----

    public function openExpiryApproval(): void
    {
        $requisition = $this->singleSelected();

        if ($requisition === null || Gate::denies('approveOnExpiry', $requisition)) {
            $this->toastError('Selecciona una requisición enviada con el plazo de revisión vencido.');

            return;
        }

        $this->expiryRequisitionId = $requisition->id;
        $this->reset('expiryReason', 'expiryObservations');
        $this->resetErrorBag();
        $this->showExpiryApproval = true;
    }

    public function approveOnExpiry(RequisitionReview $review): void
    {
        $requisition = Requisition::query()->findOrFail($this->expiryRequisitionId);
        Gate::authorize('approveOnExpiry', $requisition);

        $data = $this->validate([
            'expiryReason' => ['required', 'string'],
            'expiryObservations' => ['required', 'string', 'max:1000'],
        ], [], ['expiryReason' => 'novedad', 'expiryObservations' => 'observación']);

        try {
            $review->approveOnExpiry($requisition, $data['expiryReason'], $data['expiryObservations']);
        } catch (ValidationException $e) {
            $fields = ['reason' => 'expiryReason', 'observations' => 'expiryObservations'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($fields[$field] ?? 'expiryObservations', $messages[0]);
            }

            return;
        }

        $this->showExpiryApproval = false;
        $this->clearSelection();
        unset($this->requisitions);
        $this->toastSuccess("Requisición {$requisition->number()} aprobada tal como se pidió.");
    }

    /** @return array<int, string> */
    #[Computed]
    public function processOptions(): array
    {
        return Process::options();
    }

    // ---- Habilitar extraordinaria ----

    public function openExtraordinary(): void
    {
        Gate::authorize('enableExtraordinary', Requisition::class);
        $this->reset('extraUserId', 'extraCategory', 'extraJustification');
        $this->extraPeriodId = $this->filterPeriod !== '' ? (int) $this->filterPeriod : Period::active()?->id;
        $this->resetErrorBag();
        $this->showExtraordinary = true;
    }

    /** @return array<int, string> Empleados habilitados para pedir. */
    #[Computed]
    public function employeeOptions(): array
    {
        return User::query()->where('can_request_supplies', true)->where('status', UserStatus::Active)->orderBy('name')
            ->get(['id', 'name', 'lastname', 'identification'])
            ->mapWithKeys(fn (User $user) => [$user->id => $user->fullName().' · '.$user->identification])->all();
    }

    /** @return array<int, string> Períodos no cerrados. */
    #[Computed]
    public function openPeriodOptions(): array
    {
        return Period::query()->where('status', '!=', PeriodStatus::Closed)->orderByDesc('starts_on')->pluck('name', 'id')->all();
    }

    public function enableExtraordinary(RequisitionWorkflow $workflow): void
    {
        Gate::authorize('enableExtraordinary', Requisition::class);

        $data = $this->validate([
            'extraUserId' => ['required', 'integer'],
            'extraPeriodId' => ['required', 'integer'],
            'extraCategory' => ['required', 'string'],
            'extraJustification' => ['required', 'string', 'min:10', 'max:1000'],
        ], [], ['extraUserId' => 'empleado', 'extraPeriodId' => 'período', 'extraCategory' => 'categoría', 'extraJustification' => 'justificación']);

        try {
            $requisition = $workflow->enableExtraordinary(
                User::query()->findOrFail($data['extraUserId']),
                Period::query()->findOrFail($data['extraPeriodId']),
                $data['extraCategory'],
                $data['extraJustification'],
            );
        } catch (ValidationException $e) {
            $fields = ['user' => 'extraUserId', 'period' => 'extraPeriodId', 'category' => 'extraCategory', 'justification' => 'extraJustification'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($fields[$field] ?? 'extraUserId', $messages[0]);
            }

            return;
        }

        $this->showExtraordinary = false;
        unset($this->requisitions);
        $this->toastSuccess("Requisición extraordinaria {$requisition->number()} habilitada: el empleado ya puede llenarla y enviarla.");
    }

    // ---- Exportación ----

    protected function exportFileName(): string { return 'requisiciones'; }

    protected function exportHeadings(): array
    {
        return ['N°', 'Período', 'Empleado', 'Proceso', 'C.U.', 'Categoría', 'Tipo', 'Estado', 'Artículos', 'Enviada', 'Proceso revisor', 'Plazo de revisión', 'Revisó', 'Fecha de revisión'];
    }

    /** @param Requisition $row */
    protected function exportRow(Model $row): array
    {
        return [
            $row->number(), $row->period?->name, $row->user?->fullName(), $row->process?->name, $row->servicePoint?->code,
            $row->category, $row->type->label(), $row->status->label(), $row->getAttribute('items_count'), $row->submitted_at?->format('d/m/Y H:i'),
            $row->reviewProcess?->name, $row->review_deadline_on?->format('d/m/Y'), $row->reviewer?->fullName(), $row->reviewed_at?->format('d/m/Y H:i'),
        ];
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
            'status' => ['label' => 'Estado', 'filter' => 'filterStatus', 'type' => 'select', 'options' => RequisitionStatus::options()],
            'submitted_at' => ['label' => 'Enviada', 'filter' => null],
            'review_deadline_on' => ['label' => 'Revisión', 'filter' => 'filterReview', 'type' => 'select', 'query' => 'filterByReview',
                'options' => ['pending' => 'Pendientes', 'expired' => 'Plazo vencido', 'reviewed' => 'Revisadas']],
        ];
    }
};
?>

<div x-data>
    <div class="card">
        <div class="card-header">
            <h4 class="card-title mb-0">Requisiciones</h4>
            <p class="text-muted small mb-0">Requisiciones de todos los empleados. Abre una para ver sus artículos o devolverla a borrador; controla aquí el plazo de revisión de los directores.</p>
        </div>
        <div class="card-body">
            <x-data-table :paginator="$this->requisitions" :per-page-options="$this->perPageOptions()"
                          :columns="$this->columns()" :hidden-columns="$this->activeHiddenColumns()">
                <x-slot:toolbar-right>
                    <x-table.actions module="supply-periods" :model-class="Requisition::class" :selected="$selected" :selected-count="$this->selectedCount()"
                                     :toggle="false" :deletable="false" :restorable="false">
                        @can('enableExtraordinary', Requisition::class)
                            <x-tooltip text="Habilitar requisición extraordinaria">
                                <button type="button" id="requisitions-extraordinary" wire:click="openExtraordinary" class="btn btn-sm btn-outline-warning btn-table-icon"
                                        aria-label="Habilitar requisición extraordinaria"><i class="bi bi-lightning-charge"></i></button>
                            </x-tooltip>
                        @endcan
                        @can('extendReview', Requisition::class)
                            <x-tooltip text="Prórroga del plazo de revisión">
                                <button type="button" id="requisitions-extension" wire:click="openExtension" class="btn btn-sm btn-outline-info btn-table-icon"
                                        aria-label="Prórroga del plazo de revisión"><i class="bi bi-hourglass-split"></i></button>
                            </x-tooltip>
                            <x-tooltip text="Aprobar tal como se pidió (plazo vencido)">
                                <button type="button" id="requisitions-expiry-approval" wire:click="openExpiryApproval" class="btn btn-sm btn-outline-success btn-table-icon"
                                        aria-label="Aprobar tal como se pidió" @disabled(count($selected) !== 1)><i class="bi bi-check2-all"></i></button>
                            </x-tooltip>
                        @endcan
                    </x-table.actions>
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
                    <tr wire:key="requisition-{{ $requisition->id }}">
                        <x-table.row-checkbox :id="$requisition->id" :selected="$selected" />
                        <td class="text-nowrap"><a href="{{ route('my-requisitions.show', $requisition) }}" wire:navigate>{{ $requisition->number() }}</a></td>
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
                        <td class="text-nowrap small">
                            @if ($requisition->status->isReviewed())
                                {{ $requisition->reviewer?->fullName() }}
                                <div class="text-body-secondary">{{ $requisition->reviewed_at?->format('d/m/Y') }}@if ($requisition->approved_on_expiry) · por vencimiento @endif</div>
                            @elseif ($requisition->status === RequisitionStatus::Submitted)
                                Hasta {{ $requisition->review_deadline_on?->format('d/m/Y') }}
                                @if ($requisition->reviewExpired())<span class="badge bg-warning text-dark">Vencido</span>@endif
                                <div class="text-body-secondary">{{ $requisition->reviewProcess?->name ?? 'Sin proceso revisor' }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">Sin requisiciones</td></tr>
                @endforelse
            </x-data-table>
        </div>
    </div>

    <x-modal wire-model="showExtraordinary" title="Habilitar requisición extraordinaria" subtitle="Para un empleado puntual, con justificación" icon="bi-lightning-charge" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-12">
                    <x-forms.searchable-select name="extraUserId" id="extra-user" label="Empleado" required :options="$this->employeeOptions" placeholder="Buscar empleado…" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="extraPeriodId" id="extra-period" label="Período" required :options="$this->openPeriodOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="extraCategory" id="extra-category" label="Categoría" required :options="Article::categoryOptions()" placeholder="Seleccione…" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="extraJustification" id="extra-justification" label="Justificación" rows="3" required
                                      hint="Queda en el historial de la requisición y la ve el director." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="enableExtraordinary" submit-label="Habilitar" submit-icon="bi-lightning-charge" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire-model="showExtension" title="Prórroga del plazo de revisión" subtitle="El director podrá revisar hasta la nueva fecha" icon="bi-hourglass-split" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.select name="extPeriodId" id="ext-period" label="Período" required :options="$this->openPeriodOptions" placeholder="Seleccione…" />
                </div>
                <div class="col-md-6">
                    <x-forms.select name="extProcessId" id="ext-process" label="Director del proceso" required :options="$this->processOptions" placeholder="Seleccione…"
                                    hint="Cubre todas sus requisiciones enviadas del período." />
                </div>
                @if ($extRequisitionId)
                    <div class="col-12">
                        <x-forms.checkbox name="extOnlyRequisition" id="ext-only" :label="'Solo la requisición REQ-'.str_pad((string) $extRequisitionId, 5, '0', STR_PAD_LEFT)" />
                    </div>
                @endif
                <div class="col-md-6">
                    <x-forms.select name="extReason" id="ext-reason" label="Novedad" required :options="ReviewExtension::reasonOptions()" placeholder="Seleccione…" />
                </div>
                <div class="col-md-6">
                    <x-forms.input name="extEndsOn" id="ext-ends-on" label="Nueva fecha límite" type="date" required />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="extObservations" id="ext-observations" label="Observación" rows="3" required />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="grantExtension" submit-label="Dar prórroga" submit-icon="bi-hourglass-split" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire-model="showExpiryApproval" title="Aprobar tal como se pidió" subtitle="Venció el plazo de revisión del director" icon="bi-check2-all" size="md">
        <div class="modal-body">
            <div class="alert alert-info py-2 small">Se aprueban todas las cantidades pedidas. La novedad y la observación quedan en el historial y el empleado recibe el aviso.</div>
            <div class="row g-3">
                <div class="col-12">
                    <x-forms.select name="expiryReason" id="expiry-reason" label="Novedad" required :options="ReviewExtension::reasonOptions()" placeholder="Seleccione…" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="expiryObservations" id="expiry-observations" label="Observación" rows="3" required />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="approveOnExpiry" submit-label="Aprobar" submit-icon="bi-check2-all" />
        </x-slot:footer>
    </x-modal>
</div>

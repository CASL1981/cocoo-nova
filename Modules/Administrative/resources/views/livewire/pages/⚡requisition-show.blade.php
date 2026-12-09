<?php

use App\Enums\Status;
use App\Livewire\Concerns\ManagesModal;
use App\Livewire\Concerns\Notifies;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Administrative\App\Actions\ManageRequisitionLines;
use Modules\Administrative\App\Actions\RequisitionReview;
use Modules\Administrative\App\Actions\RequisitionWorkflow;
use Modules\Administrative\App\Models\Article;
use Modules\Administrative\App\Models\Requisition;
use Modules\Administrative\App\Enums\RequisitionStatus;
use Modules\Administrative\App\Models\RequisitionItem;
use Modules\Administrative\App\Support\ConsumptionCheck;
use Modules\Administrative\App\Support\RequisitionConsumption;
use Modules\Administrative\App\Support\RequisitionReviewRules;

/**
 * Detalle de una requisición: el empleado agrega sus artículos (solo de la categoría), la copia de la anterior
 * y la envía; el director del proceso revisor la aprueba, ajusta o rechaza (rutas my-requisitions.show y
 * requisition-reviews.show); Administrativa la consulta y, con permiso, la devuelve a borrador (comentario
 * obligatorio después del corte). En gestión muestra el panel de entrega y recibido (RequisitionDeliveryPanel).
 * El director y Administrativa ven por línea las alertas de consumo histórico (paso 11); el empleado no.
 */
new #[Layout('layouts.app')] #[Title('Requisición')] class extends Component
{
    use ManagesModal, Notifies;

    #[Locked]
    public int $requisitionId;

    // Línea en edición (null = agregar).
    #[Locked]
    public ?int $editingItemId = null;

    public int|string|null $articleId = null;

    public int|string|null $quantity = null;

    public ?string $observations = null;

    // Comentario al devolver a borrador (modal).
    public string $revertComment = '';

    // Pantalla de regreso según desde dónde se abrió (bandeja del director, Mis requisiciones o Administrativa).
    #[Locked]
    public string $backUrl = '';

    // Revisión del director: ajustar (cantidades por línea, motivo opcional) o rechazar (motivo obligatorio).
    public bool $showReview = false;

    #[Locked]
    public string $reviewMode = 'adjust';

    /** @var array<int|string, int|string|null> */
    public array $reviewQuantities = [];

    public string $reviewComment = '';

    public function mount(Requisition $requisition, RequisitionWorkflow $workflow, RequisitionReview $review): void
    {
        Gate::authorize('view', $requisition);
        $workflow->markUnsubmitted();
        $review->notifyExpired();
        $this->requisitionId = $requisition->id;
        $this->backUrl = match (true) {
            request()->routeIs('requisition-reviews.*') => route('requisition-reviews.index'),
            $requisition->user_id === auth()->id() => route('my-requisitions.index'),
            Gate::allows('viewAny', Requisition::class) => route('supply-periods.requisitions'),
            default => route('requisition-reviews.index'),
        };
    }

    #[Computed]
    public function requisition(): Requisition
    {
        return Requisition::query()->with(['period', 'user:id,name,lastname', 'process:id,name', 'servicePoint:id,code,name',
            'reviewProcess:id,name', 'reviewer:id,name,lastname'])
            ->findOrFail($this->requisitionId);
    }

    /** @return Collection<int, RequisitionItem> */
    #[Computed]
    public function items(): Collection
    {
        return $this->requisition->items()->with('article:id,code,name,unit,image_path,max_request_quantity')->orderBy('id')->get();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return Gate::allows('update', $this->requisition);
    }

    #[Computed]
    public function canReview(): bool
    {
        return Gate::allows('review', $this->requisition);
    }

    /**
     * Alertas de consumo por línea (id => resultado). Solo para quien no es el solicitante (director y Administrativa)
     * y nunca en las requisiciones Cerradas del sistema anterior.
     *
     * @return array<int, ConsumptionCheck>
     */
    #[Computed]
    public function consumptionChecks(): array
    {
        $requisition = $this->requisition;

        if ($requisition->user_id === auth()->id() || $requisition->status === RequisitionStatus::Closed) {
            return [];
        }

        return app(RequisitionConsumption::class)->check([(clone $requisition)->setRelation('items', $this->items)]);
    }

    #[Computed]
    public function showsConsumption(): bool
    {
        return $this->requisition->user_id !== auth()->id() && $this->requisition->status !== RequisitionStatus::Closed;
    }

    /** Nombres de quienes revisan hoy (para el encabezado). */
    #[Computed]
    public function approverNames(): string
    {
        return app(RequisitionReviewRules::class)->approvers($this->requisition)->map(fn ($user) => $user->fullName())->implode(', ');
    }

    /**
     * Artículos activos de la categoría que aún no están en la requisición (más el de la línea en edición).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function articleOptions(): array
    {
        $used = $this->items->pluck('article_id')->reject(fn ($id) => $id === $this->editingArticleId())->all();
        $requisition = $this->requisition;

        return Article::query()->where('category', $requisition->category)->where('status', Status::Active)
            ->whereNotIn('id', $used)->orderBy('name')->get(['id', 'code', 'name', 'unit', 'max_request_quantity'])
            ->mapWithKeys(function (Article $article) use ($requisition) {
                $max = ManageRequisitionLines::maxQuantity($article, $requisition);

                return [$article->id => "{$article->name} · {$article->unit}".($max !== null ? " · máx. {$max}" : '')];
            })->all();
    }

    private function editingArticleId(): ?int
    {
        return $this->editingItemId === null ? null : $this->items->firstWhere('id', $this->editingItemId)?->article_id;
    }

    public function editItem(int $itemId): void
    {
        Gate::authorize('update', $this->requisition);
        $item = $this->items->firstWhere('id', $itemId) ?? abort(404);

        $this->editingItemId = $item->id;
        $this->articleId = $item->article_id;
        $this->quantity = $item->requested_quantity;
        $this->observations = $item->observations;
        $this->resetErrorBag();
        unset($this->articleOptions);
    }

    public function cancelEdit(): void
    {
        $this->reset('editingItemId', 'articleId', 'quantity', 'observations');
        $this->resetErrorBag();
        unset($this->articleOptions);
    }

    public function saveItem(ManageRequisitionLines $lines): void
    {
        Gate::authorize('update', $this->requisition);

        $data = $this->validate([
            'articleId' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'observations' => ['nullable', 'string', 'max:255'],
        ], [], ['articleId' => 'artículo', 'quantity' => 'cantidad', 'observations' => 'observación']);

        $item = $this->editingItemId ? $this->items->firstWhere('id', $this->editingItemId) : null;

        try {
            $lines->save($this->requisition, [
                'article_id' => (int) $data['articleId'],
                'requested_quantity' => (int) $data['quantity'],
                'observations' => $data['observations'],
            ], $item);
        } catch (ValidationException $e) {
            $this->mapErrors($e, ['article_id' => 'articleId', 'requested_quantity' => 'quantity', 'observations' => 'observations']);

            return;
        }

        $this->cancelEdit();
        unset($this->items);
    }

    public function removeItem(int $itemId, ManageRequisitionLines $lines): void
    {
        Gate::authorize('update', $this->requisition);
        $item = $this->items->firstWhere('id', $itemId) ?? abort(404);

        $lines->remove($this->requisition, $item);
        $this->cancelEdit();
        unset($this->items);
    }

    public function copyPrevious(ManageRequisitionLines $lines): void
    {
        Gate::authorize('update', $this->requisition);

        try {
            $copied = $lines->copyPrevious($this->requisition);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        unset($this->items, $this->articleOptions);
        $this->toastSuccess($copied > 0 ? "Se copiaron {$copied} artículo(s) de tu requisición anterior." : 'No había artículos nuevos para copiar.');
    }

    public function submit(RequisitionWorkflow $workflow): void
    {
        Gate::authorize('update', $this->requisition);

        try {
            $workflow->submit($this->requisition);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        $this->refreshRequisition();
        $this->toastSuccess('Requisición enviada.');
    }

    // ---- Devolver a borrador (Administrativa) ----

    public function openRevert(): void
    {
        Gate::authorize('revert', $this->requisition);
        $this->openModal();
    }

    protected function resetModalState(): void
    {
        $this->reset('revertComment');
        $this->resetErrorBag('revertComment');
    }

    public function revert(RequisitionWorkflow $workflow): void
    {
        Gate::authorize('revert', $this->requisition);
        $this->validate(['revertComment' => ['nullable', 'string', 'max:1000']], [], ['revertComment' => 'comentario']);

        try {
            $workflow->revert($this->requisition, $this->revertComment);
        } catch (ValidationException $e) {
            $this->mapErrors($e, ['comment' => 'revertComment']);

            return;
        }

        $this->closeModal();
        $this->refreshRequisition();
        $this->toastSuccess('La requisición volvió a borrador.');
    }

    // ---- Revisión del director ----

    public function approve(RequisitionReview $review): void
    {
        Gate::authorize('review', $this->requisition);

        try {
            $review->approve($this->requisition);
        } catch (ValidationException $e) {
            $this->toastError(collect($e->errors())->flatten()->first());

            return;
        }

        $this->refreshRequisition();
        $this->toastSuccess('Requisición aprobada.');
    }

    public function openReview(string $mode): void
    {
        Gate::authorize('review', $this->requisition);
        abort_unless(in_array($mode, ['adjust', 'reject'], true), 404);

        $this->reviewMode = $mode;
        $this->reviewComment = '';
        $this->reviewQuantities = $this->items->mapWithKeys(fn (RequisitionItem $item) => [$item->id => $item->requested_quantity])->all();
        $this->resetErrorBag();
        $this->showReview = true;
    }

    public function saveReview(RequisitionReview $review): void
    {
        Gate::authorize('review', $this->requisition);
        $this->validate(['reviewComment' => ['nullable', 'string', 'max:1000']], [], ['reviewComment' => 'motivo']);

        try {
            $this->reviewMode === 'reject'
                ? $review->reject($this->requisition, $this->reviewComment)
                : $review->adjust($this->requisition, $this->reviewQuantities, $this->reviewComment);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(match (true) {
                    $field === 'comment' => 'reviewComment',
                    str_starts_with($field, 'quantities.') => 'reviewQuantities.'.substr($field, 11),
                    $field === 'quantities' => 'reviewQuantities',
                    default => 'reviewComment',
                }, $messages[0]);
            }

            return;
        }

        $this->showReview = false;
        $this->refreshRequisition();
        $this->toastSuccess($this->reviewMode === 'reject' ? 'Requisición rechazada.' : 'Revisión guardada.');
    }

    /** @param array<string, string> $fields */
    private function mapErrors(ValidationException $e, array $fields): void
    {
        foreach ($e->errors() as $field => $messages) {
            isset($fields[$field]) ? $this->addError($fields[$field], $messages[0]) : $this->toastError($messages[0]);
        }
    }

    #[On('requisition-updated')]
    public function refreshRequisition(): void
    {
        unset($this->requisition, $this->items, $this->canEdit, $this->canReview, $this->articleOptions, $this->consumptionChecks, $this->showsConsumption);
    }
};
?>

@php $requisition = $this->requisition; $period = $requisition->period; @endphp
<div x-data>
    <x-document.header :title="'Requisición '.$requisition->number().' · '.$requisition->category" icon="bi-cart3"
                       :subtitle="$requisition->type->label().' · '.$period?->name"
                       :status="$requisition->status->label()" :status-class="$requisition->status->badgeClass()"
                       :back="$backUrl">
        <x-slot:actions>
            @if ($this->canReview)
                <button type="button" class="btn btn-outline-danger btn-sm" wire:click="openReview('reject')" id="requisition-reject">
                    <i class="bi bi-x-circle"></i> Rechazar
                </button>
                <button type="button" class="btn btn-outline-primary btn-sm" wire:click="openReview('adjust')" id="requisition-adjust">
                    <i class="bi bi-sliders"></i> Ajustar
                </button>
                <button type="button" class="btn btn-primary btn-sm" id="requisition-approve"
                        x-on:click="confirmAction({ title: 'Aprobar requisición', text: 'Se aprueban todas las cantidades pedidas.', icon: 'question', confirmButtonText: 'Sí, aprobar' }).then(() => $wire.approve()).catch(() => {})">
                    <i class="bi bi-check2-circle"></i> Aprobar
                </button>
            @endif
            @can('revert', $requisition)
                <button type="button" class="btn btn-outline-warning btn-sm" wire:click="openRevert" id="requisition-revert">
                    <i class="bi bi-arrow-counterclockwise"></i> Volver a borrador
                </button>
            @endcan
        </x-slot:actions>

        <x-document.section title="Solicitante" icon="bi-person">
            <x-document.field label="Empleado" :value="$requisition->user?->fullName()" />
            <x-document.field label="Proceso" :value="$requisition->process?->name" />
            <x-document.field label="C.U." :value="$requisition->servicePoint ? $requisition->servicePoint->code.' - '.$requisition->servicePoint->name : null" />
        </x-document.section>
        <x-document.section title="Período" icon="bi-calendar3">
            <x-document.field label="Período" :value="$period?->name" />
            <x-document.field label="Fecha de corte" :value="$period?->cutoff_on->format('d/m/Y')" />
            <x-document.field label="Enviada" :value="$requisition->submitted_at?->format('d/m/Y H:i')" />
        </x-document.section>
        @if ($requisition->status === \Modules\Administrative\App\Enums\RequisitionStatus::Submitted || $requisition->status->isReviewed())
            <x-document.section title="Revisión" icon="bi-clipboard-check" id="requisition-review-section">
                @if ($requisition->status->isReviewed())
                    <x-document.field label="Resultado" :value="$requisition->status->label().($requisition->approved_on_expiry ? ' (por vencimiento del plazo)' : '')" />
                    <x-document.field label="Revisó" :value="$requisition->reviewer?->fullName().' · '.$requisition->reviewed_at?->format('d/m/Y H:i')" />
                    @if ($requisition->review_comment)
                        <x-document.field label="Motivo" :value="$requisition->review_comment" />
                    @endif
                @else
                    <x-document.field label="Revisa" :value="$this->approverNames !== '' ? $this->approverNames : 'Sin director asignado'" />
                    <x-document.field label="Plazo de revisión" :value="$requisition->review_deadline_on?->format('d/m/Y').($requisition->reviewExpired() ? ' (vencido)' : '')" />
                @endif
            </x-document.section>
        @endif
        @if ($requisition->justification)
            <x-document.section title="Justificación (extraordinaria)" icon="bi-chat-left-text">
                <x-document.field label="Motivo" :value="$requisition->justification" />
            </x-document.section>
        @endif
    </x-document.header>

    <x-document.lines title="Artículos" icon="bi-basket" :entry-title="$editingItemId ? 'Editar artículo' : 'Agregar artículo'" :editing="(bool) $editingItemId">
        <x-slot:actions>
            @if ($this->canEdit)
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="copyPrevious" id="requisition-copy">
                    <i class="bi bi-copy"></i> Copiar mi requisición anterior
                </button>
                <button type="button" class="btn btn-primary btn-sm" id="requisition-submit"
                        x-on:click="confirmAction({ title: 'Enviar requisición', text: 'Después de enviarla ya no podrás modificarla.', icon: 'question', confirmButtonText: 'Sí, enviar' }).then(() => $wire.submit()).catch(() => {})">
                    <i class="bi bi-send"></i> Enviar
                </button>
            @endif
        </x-slot:actions>

        @if ($this->canEdit)
            <x-slot:entry>
                <div class="row g-3">
                    <div class="col-md-6">
                        <x-forms.searchable-select name="articleId" id="requisition-article" label="Artículo" required
                                                   :options="$this->articleOptions" placeholder="Buscar artículo…" />
                    </div>
                    <div class="col-md-2">
                        <x-forms.input name="quantity" id="requisition-quantity" label="Cantidad" type="number" min="1" required />
                    </div>
                    <div class="col-md-4">
                        <x-forms.input name="observations" id="requisition-observations" label="Observación" maxlength="255"
                                       hint="Ej. color o presentación." />
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="button" class="btn btn-primary btn-sm" wire:click="saveItem" wire:loading.attr="disabled" wire:target="saveItem" id="requisition-add">
                            <i class="bi {{ $editingItemId ? 'bi-check2' : 'bi-plus-lg' }}"></i> {{ $editingItemId ? 'Guardar cambios' : 'Agregar' }}
                        </button>
                        @if ($editingItemId)
                            <button type="button" class="btn btn-light btn-sm" wire:click="cancelEdit">Cancelar</button>
                        @endif
                    </div>
                </div>
            </x-slot:entry>
        @elseif ($this->consumptionChecks !== [])
            @php $checks = collect($this->consumptionChecks); $over = $checks->filter->isOver()->count(); $new = $checks->count() - $over; @endphp
            <x-slot:notice>
                <div class="alert alert-warning py-2 small" id="requisition-consumption-summary">
                    <i class="bi bi-graph-up-arrow"></i>
                    @if ($over > 0){{ $over }} línea(s) sobre el consumo habitual del empleado.@endif
                    @if ($new > 0){{ $new }} artículo(s) nuevo(s) para el empleado.@endif
                    Pasa el cursor sobre la marca de cada línea para ver el detalle.
                </div>
            </x-slot:notice>
        @elseif ($requisition->status === \Modules\Administrative\App\Enums\RequisitionStatus::Draft && $requisition->user_id === auth()->id())
            <x-slot:notice>
                <div class="alert alert-warning py-2 small">Ya pasó la fecha de corte: esta requisición no se puede modificar ni enviar.</div>
            </x-slot:notice>
        @endif

        <div class="table-responsive border rounded document-lines-table">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th class="col-fit">Código</th>
                        <th>Artículo</th>
                        <th class="col-fit">Unidad</th>
                        <th class="col-fit text-end">Cantidad</th>
                        @if ($requisition->status->isReviewed())
                            <th class="col-fit text-end">Aprobada</th>
                        @endif
                        @if ($this->showsConsumption)
                            <th class="col-fit">Consumo</th>
                        @endif
                        <th>Observación</th>
                        <th class="col-fit text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->items as $item)
                        <tr wire:key="requisition-item-{{ $item->id }}" @class(['table-active' => $editingItemId === $item->id])>
                            <td class="text-nowrap">{{ $item->article?->code }}</td>
                            <td>
                                @if ($item->article?->imageUrl())
                                    <img src="{{ $item->article->imageUrl() }}" alt="" class="article-thumb" loading="lazy">
                                @endif
                                {{ $item->article?->name }}
                            </td>
                            <td class="text-nowrap">{{ $item->article?->unit }}</td>
                            <td class="text-end fw-semibold">{{ $item->requested_quantity }}</td>
                            @if ($requisition->status->isReviewed())
                                <td @class(['text-end fw-semibold', 'text-danger' => $item->approved_quantity !== $item->requested_quantity])>{{ $item->approved_quantity }}</td>
                            @endif
                            @if ($this->showsConsumption)
                                <td class="text-nowrap">
                                    @if ($check = $this->consumptionChecks[$item->id] ?? null)
                                        <x-tooltip :text="$check->detail()" wide>
                                            <span class="badge {{ $check->badgeClass() }}" id="consumption-{{ $item->id }}">{{ $check->label() }}</span>
                                        </x-tooltip>
                                    @endif
                                </td>
                            @endif
                            <td>{{ $item->observations }}</td>
                            <td class="text-end text-nowrap">
                                @if ($this->canEdit)
                                    <x-tooltip text="Editar">
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-table-icon" wire:click="editItem({{ $item->id }})"
                                                aria-label="Editar {{ $item->article?->name }}"><i class="bi bi-pencil-square"></i></button>
                                    </x-tooltip>
                                    <x-tooltip text="Quitar">
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-table-icon" aria-label="Quitar {{ $item->article?->name }}"
                                                x-on:click="confirmAction({ title: 'Quitar artículo' }).then(() => $wire.removeItem({{ $item->id }})).catch(() => {})"><i class="bi bi-trash3"></i></button>
                                    </x-tooltip>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-document.empty-row :colspan="6 + (int) $requisition->status->isReviewed() + (int) $this->showsConsumption" text="La requisición aún no tiene artículos"
                                              :hint="$this->canEdit ? 'Agrégalos con el formulario o copia tu requisición anterior.' : null" />
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-document.lines>

    @if ($requisition->status->isManaged())
        <div class="mt-4">
            <livewire:administrative::requisitions.requisition-delivery-panel :requisition-id="$requisition->id" :key="'delivery-panel-'.$requisition->id" />
        </div>
    @endif

    <div class="card mt-4">
        <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-clock-history me-1"></i> Historial</h5></div>
        <div class="card-body">
            <ul class="list-unstyled mb-0 small" id="requisition-history">
                @foreach ($requisition->logs()->with('creator:id,name,lastname')->latest('id')->get() as $log)
                    <li class="mb-2" wire:key="log-{{ $log->id }}">
                        <strong>{{ $log->action->label() }}</strong> · {{ $log->created_at?->format('d/m/Y H:i') }}
                        @if ($log->creator) · {{ $log->creator->fullName() }} @endif
                        @if ($log->comment)<div class="text-body-secondary">{{ $log->comment }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <x-modal wire-model="showReview" :title="$reviewMode === 'reject' ? 'Rechazar requisición' : 'Ajustar cantidades'"
             :subtitle="$reviewMode === 'reject' ? 'El rechazo es definitivo; el empleado verá el motivo' : 'Entre 0 y la cantidad pedida; el empleado verá el motivo'"
             :icon="$reviewMode === 'reject' ? 'bi-x-circle' : 'bi-sliders'" size="lg">
        <div class="modal-body">
            @if ($reviewMode === 'adjust')
                @error('reviewQuantities')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                <div class="table-responsive border rounded document-lines-table mb-3">
                    <table class="table align-middle mb-0" id="review-quantities">
                        <thead>
                            <tr><th>Artículo</th><th class="col-fit text-end">Pedida</th><th class="col-fit">Aprobada</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($this->items as $item)
                                <tr wire:key="review-item-{{ $item->id }}">
                                    <td>
                                        {{ $item->article?->name }} <span class="small text-body-secondary">· {{ $item->article?->unit }}</span>
                                        @if ($check = $this->consumptionChecks[$item->id] ?? null)
                                            <x-tooltip :text="$check->detail()" wide><span class="badge {{ $check->badgeClass() }}">{{ $check->label() }}</span></x-tooltip>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $item->requested_quantity }}</td>
                                    <td style="width: 9rem">
                                        <input type="number" min="0" max="{{ $item->requested_quantity }}" wire:model="reviewQuantities.{{ $item->id }}"
                                               id="review-quantity-{{ $item->id }}" aria-label="Cantidad aprobada de {{ $item->article?->name }}"
                                               @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has('reviewQuantities.'.$item->id)])>
                                        @error('reviewQuantities.'.$item->id)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <x-forms.textarea name="reviewComment" id="review-comment" :label="$reviewMode === 'reject' ? 'Motivo del rechazo' : 'Motivo del ajuste'" rows="3"
                              :required="$reviewMode === 'reject'" />
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveReview" :submit-label="$reviewMode === 'reject' ? 'Rechazar' : 'Guardar revisión'"
                                   :submit-icon="$reviewMode === 'reject' ? 'bi-x-circle' : 'bi-check2'" />
        </x-slot:footer>
    </x-modal>

    <x-modal wire-model="show" title="Volver a borrador" subtitle="El empleado podrá corregirla y enviarla de nuevo" icon="bi-arrow-counterclockwise" size="md">
        <div class="modal-body">
            @if ($period?->cutoffPassed())
                <div class="alert alert-warning py-2 small">Ya pasó la fecha de corte: el comentario es obligatorio y queda en el historial.</div>
            @endif
            <x-forms.textarea name="revertComment" id="revert-comment" label="Comentario" rows="3" :required="(bool) $period?->cutoffPassed()" />
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="revert" submit-label="Volver a borrador" submit-icon="bi-arrow-counterclockwise" />
        </x-slot:footer>
    </x-modal>
</div>

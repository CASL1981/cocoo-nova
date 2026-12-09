<?php

use App\Livewire\Concerns\Notifies;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Modules\Administrative\App\Actions\ReevaluationWorkflow;
use Modules\Administrative\App\Enums\ReevaluationResult;
use Modules\Administrative\App\Models\Reevaluation;
use Modules\Administrative\App\Models\ReevaluationDocument;
use Modules\Administrative\App\Models\ReevaluationItem;
use Modules\Administrative\App\Support\ReevaluationPdf;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Storage;

/**
 * Detalle de una reevaluación de proveedor (FO-400-38): en Borrador se califica cada criterio con uno de sus tres
 * parámetros (la calificación y el resultado se ven en vivo), se edita el encabezado y se cargan soportes; Finalizar
 * la cierra (provider-reevaluations-process) y Reabrir la devuelve a Borrador (-reverse). PDF con el formato.
 */
new #[Layout('layouts.app')] #[Title('Reevaluación')] class extends Component
{
    use Notifies, WithFileUploads;

    #[Locked]
    public int $reevaluationId;

    // Encabezado (modal).
    public bool $showHeader = false;

    /** @var array{evaluated_on: string, supply_description: string, conditions: ?string, observations: ?string} */
    public array $header = ['evaluated_on' => '', 'supply_description' => '', 'conditions' => null, 'observations' => null];

    // Soporte nuevo.
    public string $documentDescription = '';

    public ?TemporaryUploadedFile $documentFile = null;

    public function mount(Reevaluation $reevaluation): void
    {
        Gate::authorize('view', $reevaluation);
        $this->reevaluationId = $reevaluation->id;
    }

    #[Computed]
    public function reevaluation(): Reevaluation
    {
        return Reevaluation::withTrashed()
            ->with(['linkage.provider:id,name,identification', 'linkage.evaluationCriterion', 'documents.uploader:id,name,lastname', 'finalizer:id,name,lastname'])
            ->findOrFail($this->reevaluationId);
    }

    /** @return Collection<int, ReevaluationItem> */
    #[Computed]
    public function items(): Collection
    {
        return $this->reevaluation->items()->get();
    }

    /** @return array{score: float, result: ReevaluationResult}|null */
    #[Computed]
    public function grade(): ?array
    {
        return Reevaluation::grade($this->items);
    }

    #[Computed]
    public function editable(): bool
    {
        return Gate::allows('update', $this->reevaluation);
    }

    private function refresh(): void
    {
        unset($this->reevaluation, $this->items, $this->grade, $this->editable);
    }

    /** @param  callable(): mixed  $action */
    private function run(callable $action, ?string $success = null, string $errorPrefix = ''): bool
    {
        try {
            $action();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $errorPrefix !== '' ? $this->addError($errorPrefix.$field, $messages[0]) : $this->toastError($messages[0]);
            }

            return false;
        }

        $this->refresh();

        if ($success !== null) {
            $this->toastSuccess($success);
        }

        return true;
    }

    public function score(int $itemId, int $scale, ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('update', $this->reevaluation);
        $current = $this->items->firstWhere('id', $itemId)?->scale;
        $this->run(fn () => $workflow->score($this->reevaluation, $itemId, $current === $scale ? null : $scale));
    }

    public function openHeader(): void
    {
        Gate::authorize('update', $this->reevaluation);
        $this->resetErrorBag();
        $reevaluation = $this->reevaluation;
        $this->header = [
            'evaluated_on' => $reevaluation->evaluated_on->toDateString(), 'supply_description' => $reevaluation->supply_description,
            'conditions' => $reevaluation->conditions, 'observations' => $reevaluation->observations,
        ];
        $this->showHeader = true;
    }

    public function saveHeader(ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('update', $this->reevaluation);
        $data = $this->validate([
            'header.evaluated_on' => ['required', 'date', 'before_or_equal:today'],
            'header.supply_description' => ['required', 'string', 'max:255'],
            'header.conditions' => ['nullable', 'string', 'max:5000'],
            'header.observations' => ['nullable', 'string', 'max:20000'],
        ], [], [
            'header.evaluated_on' => 'fecha', 'header.supply_description' => 'B/S que provee',
            'header.conditions' => 'criterios condicionados', 'header.observations' => 'observaciones',
        ])['header'];

        $data = array_map(fn ($value) => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $data);

        if ($this->run(fn () => $workflow->updateHeader($this->reevaluation, $data), 'Encabezado actualizado', 'header.')) {
            $this->showHeader = false;
        }
    }

    public function addDocument(ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('update', $this->reevaluation);
        $this->validate([
            'documentDescription' => ['required', 'string', 'max:150'],
            'documentFile' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,xlsx,xls,docx,doc', 'max:10240'],
        ], [], ['documentDescription' => 'descripción del soporte', 'documentFile' => 'archivo']);

        $file = $this->documentFile;

        if ($file !== null && $this->run(fn () => $workflow->addDocument($this->reevaluation, trim($this->documentDescription), $file, auth()->user()), 'Soporte cargado')) {
            $this->reset('documentDescription', 'documentFile');
        }
    }

    public function removeDocument(int $documentId, ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('update', $this->reevaluation);
        $document = $this->reevaluation->documents()->findOrFail($documentId);
        $this->run(fn () => $workflow->removeDocument($document), 'Soporte eliminado');
    }

    public function downloadDocument(int $documentId): StreamedResponse
    {
        Gate::authorize('view', $this->reevaluation);
        $document = ReevaluationDocument::query()->where('reevaluation_id', $this->reevaluationId)->findOrFail($documentId);

        return Storage::disk(ReevaluationDocument::DISK)->download($document->path, $document->original_name);
    }

    public function finalize(ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('finalize', $this->reevaluation);
        $this->run(fn () => $workflow->finalize($this->reevaluation, auth()->user()), 'Reevaluación finalizada');
    }

    public function reopen(ReevaluationWorkflow $workflow): void
    {
        Gate::authorize('reopen', $this->reevaluation);
        $this->run(fn () => $workflow->reopen($this->reevaluation), 'Reevaluación reabierta en Borrador');
    }

    public function downloadPdf(): StreamedResponse
    {
        Gate::authorize('view', $this->reevaluation);
        $reevaluation = $this->reevaluation;

        return response()->streamDownload(fn () => print ReevaluationPdf::render($reevaluation), ReevaluationPdf::fileName($reevaluation), ['Content-Type' => 'application/pdf']);
    }
};
?>

@php
    $reevaluation = $this->reevaluation;
    $provider = $reevaluation->linkage->provider;
    $criterion = $reevaluation->linkage->evaluationCriterion;
    $grade = $this->grade;
    $editable = $this->editable;
    $number = fn (float $value) => number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
@endphp

<div x-data>
    <x-document.header :title="'Reevaluación '.$reevaluation->year.' · '.$provider->name" icon="bi-clipboard-check"
                       :subtitle="Reevaluation::FORM['code'].' v'.Reevaluation::FORM['version'].' · '.$reevaluation->supply_type->label().' · '.$reevaluation->supply_description"
                       :status="$reevaluation->status->label()" :status-class="$reevaluation->status->badgeClass()" :back="route('provider-reevaluations.index')">
        <x-slot:actions>
            <x-tooltip text="Descargar PDF (FO-400-38)">
                <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="downloadPdf" id="reevaluation-pdf" aria-label="Descargar PDF"><i class="bi bi-filetype-pdf"></i></button>
            </x-tooltip>
            @if ($editable)
                <button type="button" class="btn btn-outline-primary btn-sm" wire:click="openHeader" id="reevaluation-edit-header"><i class="bi bi-pencil"></i> Editar encabezado</button>
            @endif
            @can('reopen', $reevaluation)
                <button type="button" class="btn btn-outline-warning btn-sm" id="reevaluation-reopen"
                        x-on:click="confirmAction({ title: 'Reabrir reevaluación', text: 'Vuelve a Borrador para corregirla; la calificación se recalcula al finalizar.', icon: 'question', confirmButtonText: 'Sí, reabrir' }).then(() => $wire.reopen()).catch(() => {})">
                    <i class="bi bi-arrow-counterclockwise"></i> Reabrir
                </button>
            @endcan
            @can('finalize', $reevaluation)
                <button type="button" class="btn btn-primary btn-sm" id="reevaluation-finalize" @disabled($grade === null)
                        x-on:click="confirmAction({ title: 'Finalizar reevaluación', text: 'Calificación {{ $grade ? $number($grade['score']) : '' }}: {{ $grade ? $grade['result']->label() : '' }}. Después no se modifica.', icon: 'question', confirmButtonText: 'Sí, finalizar' }).then(() => $wire.finalize()).catch(() => {})">
                    <i class="bi bi-check2-circle"></i> Finalizar
                </button>
            @endcan
        </x-slot:actions>

        <x-document.section title="Proveedor" icon="bi-truck">
            <x-document.field label="Nombre">
                <a href="{{ route('administrative-providers.show', $reevaluation->provider_linkage_id) }}" wire:navigate>{{ $provider->name }}</a>
            </x-document.field>
            <x-document.field label="NIT" :value="$provider->identification" />
            <x-document.field label="Criterio de evaluación">
                @if ($criterion)
                    <span class="badge {{ $criterion->impact->badgeClass() }} me-1">Impacto {{ $criterion->impact->label() }}</span>{{ $criterion->description }}
                @else - @endif
            </x-document.field>
            <x-document.field label="B/S que provee" :value="$reevaluation->supply_type->label().' · '.$reevaluation->supply_description" />
        </x-document.section>

        <x-document.section title="Reevaluación" icon="bi-calendar-check">
            <x-document.field label="Fecha" :value="$reevaluation->evaluated_on->format('Y/m/d')" />
            <x-document.field label="Año evaluado" :value="(string) $reevaluation->year" />
            <x-document.field label="Finalizada" :value="$reevaluation->finalized_at ? $reevaluation->finalized_at->format('Y/m/d H:i').' · '.$reevaluation->finalizer?->fullName() : null" />
        </x-document.section>

        <x-document.section title="Resultado" icon="bi-speedometer2">
            <x-document.field label="Calificación">
                <span class="fs-5 fw-semibold" id="reevaluation-score">{{ $grade ? $number($grade['score']) : '-' }}</span> <span class="text-body-secondary">de 100</span>
            </x-document.field>
            <x-document.field label="Resultado">
                @if ($grade)
                    <span class="badge {{ $grade['result']->badgeClass() }}" id="reevaluation-result">{{ $grade['result']->label() }}</span>
                @else
                    <span class="text-body-secondary small">Califica todos los criterios.</span>
                @endif
            </x-document.field>
            <x-document.field label="Rangos">
                <span class="small">@foreach (ReevaluationResult::cases() as $result){{ $result->range() }} {{ $result->label() }}@if (! $loop->last) · @endif @endforeach</span>
            </x-document.field>
        </x-document.section>
    </x-document.header>

    <x-document.lines title="Criterios para la calificación de desempeño" icon="bi-list-check">
        @if ($editable)
            <x-slot:notice>
                <div class="alert alert-info py-2 small mb-0"><i class="bi bi-hand-index" aria-hidden="true"></i> Haz clic en la escala obtenida: los parámetros describen los puntos de referencia y los números sin texto son valores intermedios. Otro clic la quita.</div>
            </x-slot:notice>
        @endif

        <div class="table-responsive border rounded document-lines-table">
            <table class="table align-middle" id="reevaluation-items">
                <thead>
                    <tr>
                        <th class="col-fit">#</th>
                        <th>Criterio</th>
                        <th class="col-fit text-end">Peso</th>
                        <th>Parámetro (escala)</th>
                        <th class="col-fit text-end">Puntaje real</th>
                        <th class="col-fit text-end">Puntaje máximo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->items as $item)
                        <tr wire:key="reevaluation-item-{{ $item->id }}">
                            <td class="col-fit">{{ $loop->iteration }}</td>
                            <td>
                                <span class="fw-semibold">{{ $item->name }}</span>
                                @if ($item->description)<small class="d-block text-body-secondary">{{ $item->description }}</small>@endif
                            </td>
                            <td class="col-fit text-end">{{ $item->weight }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 reevaluation-parameters">
                                    @foreach ($item->scaleOptions() as $value => $label)
                                        <button type="button" @disabled(! $editable) wire:click="score({{ $item->id }}, {{ $value }})"
                                                id="reevaluation-item-{{ $item->id }}-{{ $value }}" @if ($label === null) aria-label="Escala {{ $value }}" @endif
                                                @class(['btn btn-sm text-start', 'btn-primary' => $item->scale === $value, 'btn-outline-secondary' => $item->scale !== $value])>
                                            <span @class(['badge bg-light text-dark', 'me-1' => $label !== null])>{{ $value }}</span>{{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                            </td>
                            <td class="col-fit text-end">{{ $item->scale === null ? '-' : $item->points() }}</td>
                            <td class="col-fit text-end">{{ $item->maxPoints() }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="2" class="text-end">Totales</td>
                        <td class="col-fit text-end">{{ $this->items->sum('weight') }}</td>
                        <td class="text-end">Calificación = puntaje real ÷ puntaje máximo × 100</td>
                        <td class="col-fit text-end">{{ $this->items->sum(fn ($item) => $item->points()) }}</td>
                        <td class="col-fit text-end">{{ $this->items->sum(fn ($item) => $item->maxPoints()) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-document.lines>

    <div class="row g-3 mt-0">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-chat-left-text" aria-hidden="true"></i> Criterios condicionados y observaciones</h5></div>
                <div class="card-body">
                    <h6 class="small text-uppercase text-body-secondary">Criterios condicionados</h6>
                    <p class="mb-3" style="white-space: pre-line">{{ $reevaluation->conditions ?? 'Sin criterios condicionados.' }}</p>
                    <h6 class="small text-uppercase text-body-secondary">Observaciones</h6>
                    <p class="mb-0" id="reevaluation-observations" style="white-space: pre-line">{{ $reevaluation->observations ?? 'Sin observaciones.' }}</p>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-paperclip" aria-hidden="true"></i> Soportes</h5></div>
                <div class="card-body">
                    <ul class="list-group mb-3" id="reevaluation-documents">
                        @forelse ($reevaluation->documents as $document)
                            <li class="list-group-item d-flex align-items-center gap-2" wire:key="reevaluation-document-{{ $document->id }}">
                                <i class="bi bi-file-earmark" aria-hidden="true"></i>
                                <span class="me-auto">
                                    {{ $document->description }}
                                    <small class="d-block text-body-secondary">{{ $document->original_name }} · {{ $document->uploader?->fullName() }}</small>
                                </span>
                                <x-tooltip text="Descargar">
                                    <button type="button" class="btn btn-table-icon btn-outline-secondary" wire:click="downloadDocument({{ $document->id }})" aria-label="Descargar"><i class="bi bi-download"></i></button>
                                </x-tooltip>
                                @if ($editable)
                                    <x-tooltip text="Quitar">
                                        <button type="button" class="btn btn-table-icon btn-outline-danger" aria-label="Quitar"
                                                x-on:click="confirmAction({ title: 'Quitar soporte', text: '{{ addslashes($document->description) }}', icon: 'warning', confirmButtonText: 'Sí, quitar' }).then(() => $wire.removeDocument({{ $document->id }})).catch(() => {})"><i class="bi bi-trash"></i></button>
                                    </x-tooltip>
                                @endif
                            </li>
                        @empty
                            <li class="list-group-item text-body-secondary small">Sin soportes (ej. certificado de la ARL, casos de soporte).</li>
                        @endforelse
                    </ul>

                    @if ($editable)
                        <div class="row g-2 align-items-end" id="reevaluation-document-form">
                            <div class="col-md-5">
                                <x-forms.input name="documentDescription" id="reevaluation-document-description" label="Descripción" maxlength="150" />
                            </div>
                            <div class="col-md-5">
                                <x-forms.field id="reevaluation-document-file" name="documentFile" label="Archivo">
                                    <input id="reevaluation-document-file" type="file" wire:model="documentFile" @class(['form-control', 'is-invalid' => $errors->has('documentFile')])>
                                </x-forms.field>
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-outline-primary w-100" wire:click="addDocument" wire:loading.attr="disabled" wire:target="addDocument,documentFile">
                                    <i class="bi bi-upload"></i> Cargar
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <x-modal wire-model="showHeader" title="Editar encabezado" subtitle="Reevaluación FO-400-38" icon="bi-pencil" size="lg">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <x-forms.input name="header.evaluated_on" id="reevaluation-header-date" label="Fecha" type="date" required />
                </div>
                <div class="col-md-8">
                    <x-forms.input name="header.supply_description" id="reevaluation-header-supply" label="B/S que provee" required maxlength="255" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="header.conditions" id="reevaluation-header-conditions" label="Criterios condicionados" rows="3" />
                </div>
                <div class="col-12">
                    <x-forms.textarea name="header.observations" id="reevaluation-header-observations" label="Observaciones" rows="8" />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveHeader" />
        </x-slot:footer>
    </x-modal>
</div>

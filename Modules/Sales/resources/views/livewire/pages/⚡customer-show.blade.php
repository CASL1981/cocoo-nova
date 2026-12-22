<?php

use App\Livewire\Concerns\Notifies;
use App\Livewire\Concerns\SignsElectronically;
use App\Models\User;
use App\Settings\CompanySettings;
use App\Models\CharacteristicOption;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Sales\App\Actions\CustomerFormInvitations;
use Modules\Sales\App\Actions\CustomerWorkflow;
use Modules\Sales\App\Actions\UpdateCustomerInternal;
use Modules\Sales\App\Enums\CustomerApprover;
use Modules\Sales\App\Livewire\Concerns\EditsCustomerVersionLines;
use Modules\Sales\App\Livewire\Forms\CustomerInternalForm;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerDocument;
use Modules\Sales\App\Models\CustomerVersion;
use Modules\Sales\App\Support\CustomerApprovalRules;
use Modules\Sales\App\Support\CustomerDeclarations;
use Modules\Sales\App\Support\CustomerVersionPdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ventas → Clientes → detalle (ruta customers.show): datos del cliente, espacio reservado de la empresa y el formato
 * de su versión de trabajo (la abierta o, si no hay, la vigente), con sus líneas: accionistas (jurídica), grupo
 * familiar PEP y anexos. Las líneas solo se modifican en Borrador y con permiso de editar (CustomerPolicy::update).
 * La información financiera y PEP solo se muestra con customers-process (viewSensitive).
 *
 * Flujo del formato (CustomerWorkflow, autorizado por CustomerPolicy): enviar, verificar, cumplimiento y aprobar se
 * firman con contraseña (SignsElectronically); la firma física de Gerencia, rechazar, devolver, corregir y abrir la
 * actualización anual no. El historial lista todas las versiones con su PDF.
 */
new #[Layout('layouts.app')] #[Title('Cliente')] class extends Component
{
    use EditsCustomerVersionLines, Notifies, SignsElectronically, WithFileUploads;

    #[Locked]
    public int $customerId;

    /** Observaciones de la firma; obligatorias al rechazar. */
    public string $reviewNotes = '';

    /** Fecha de consulta en listas restrictivas (obligatoria al verificar). */
    public ?string $restrictiveListsCheckedOn = null;

    /** Acta del Consejo de Administración (aprobación de un asociado). */
    public string $minutesNumber = '';

    public ?string $minutesDate = null;

    /** Registro de la firma física de Gerencia. */
    public bool $showPhysicalApproval = false;

    public ?string $approvalSignedOn = null;

    /** Envío del enlace al cliente (fase 3): modal y correo de destino. */
    public bool $showInvitation = false;

    public string $invitationEmail = '';

    /** Espacio reservado de la empresa editado aparte del formato (cualquier estado; 2026-12-22). */
    public bool $showInternal = false;

    public CustomerInternalForm $internalForm;

    public function mount(int $customer): void
    {
        $this->customerId = Customer::withTrashed()->findOrFail($customer)->id;
        Gate::authorize('view', $this->customer);
    }

    #[Computed]
    public function customer(): Customer
    {
        return Customer::withTrashed()->with(['municipality.parent', 'openVersion', 'latestVersion', 'legacyUpdates', 'seller:id,name,lastname'])->findOrFail($this->customerId);
    }

    /** Versión que se muestra: la abierta (Borrador o en revisión) o, si no hay, la vigente. */
    #[Computed]
    public function version(): ?CustomerVersion
    {
        $customer = $this->customer;
        $id = $customer->openVersion?->id ?? $customer->current_version_id ?? $customer->versions()->max('id');

        return $id === null ? null : CustomerVersion::query()->with([
            'contacts', 'shareholders', 'pepRelatives', 'documents.uploader', 'municipality', 'department', 'country', 'nationality',
            'birthDepartment', 'birthMunicipality', 'foreignAccountCountry', 'economicActivity', 'signatures',
            'submitter:id,name,lastname', 'verifier:id,name,lastname', 'complianceOfficer:id,name,lastname',
            'approverUser:id,name,lastname', 'rejecter:id,name,lastname', 'latestInvitation.sender:id,name,lastname',
        ])->find($id);
    }

    /**
     * Historial de versiones del cliente (de la más reciente a la más antigua), para descargar su PDF.
     *
     * @return Collection<int, CustomerVersion>
     */
    #[Computed]
    public function versions(): Collection
    {
        return CustomerVersion::query()->where('customer_id', $this->customerId)->orderByDesc('number')
            ->get(['id', 'customer_id', 'number', 'person_type', 'request_type', 'status', 'created_at', 'approved_at'])->toBase();
    }

    /**
     * Quién aprueba el formato en trámite o vigente y quiénes pueden firmar hoy; physical = Gerencia firma en papel.
     *
     * @return array{label: string, approver: CustomerApprover, names: list<string>, physical: bool}|null
     */
    #[Computed]
    public function approval(): ?array
    {
        $version = $this->version;

        if ($version === null) {
            return null;
        }

        $rules = app(CustomerApprovalRules::class);
        $approver = $rules->approverFor($version);

        return ['label' => $approver->label(), 'approver' => $approver, 'names' => $rules->approverNames($version), 'physical' => $rules->approvalIsPhysical($version)];
    }

    /** Oficial de cumplimiento y suplente configurados (para informar a quién le corresponde), o null. */
    #[Computed]
    public function complianceOfficerName(): ?string
    {
        $ids = app(CompanySettings::class)->complianceOfficerIds();

        return User::query()->whereKey($ids)->get(['id', 'name', 'lastname'])->map(fn (User $user) => $user->fullName())->join(' o su suplente ') ?: null;
    }

    /** Se pueden modificar las líneas: Borrador y permiso de editar el cliente. */
    #[Computed]
    public function editing(): bool
    {
        return Gate::allows('update', $this->customer);
    }

    #[Computed]
    public function canViewSensitive(): bool
    {
        return Gate::allows('viewSensitive', Customer::class);
    }

    #[On('customer-saved')]
    public function refreshCustomer(): void
    {
        $this->refreshAll();
    }

    // ── Flujo del formato ────────────────────────────────────────────────────────

    /**
     * Pasos que se firman con contraseña (lista blanca de openSignature).
     *
     * @return array<string, array{label: string, warning?: string}>
     */
    protected function signatureActions(): array
    {
        return [
            'submit' => ['label' => 'Envío a verificación', 'warning' => 'El borrador no podrá editarse mientras esté en revisión.'],
            'verify' => ['label' => 'Verificación de la información'],
            'certifyCompliance' => ['label' => 'Verificación del oficial de cumplimiento'],
            'approve' => ['label' => 'Aprobación de la vinculación del cliente', 'warning' => 'El formato quedará vigente por 12 meses.'],
        ];
    }

    /** Abre la actualización anual (o el primer formato de un cliente de la carga inicial). */
    public function startUpdate(CustomerWorkflow $workflow): void
    {
        Gate::authorize('startUpdate', $this->customer);
        $this->runWorkflow(fn () => $workflow->startUpdate($this->customer), 'Formato abierto en Borrador');
    }

    /** Abre la edición del espacio reservado con los valores actuales del cliente. */
    public function openInternal(): void
    {
        Gate::authorize('updateInternal', $this->customer);
        $this->internalForm->reset();
        $this->resetErrorBag();
        $this->internalForm->setCustomer($this->customer);
        $this->showInternal = true;
    }

    /** Guarda el espacio reservado (UpdateCustomerInternal: el cambio de asociado no se permite con el formato en revisión). */
    public function saveInternal(UpdateCustomerInternal $action): void
    {
        Gate::authorize('updateInternal', $this->customer);
        // Solo el cliente para las reglas (las opciones guardadas); los valores son los que se editaron.
        $this->internalForm->customer = $this->customer;
        $data = $this->internalForm->payload();

        try {
            $action->execute($this->customer, $data);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError("internalForm.{$field}", $messages[0]);
            }

            return;
        }

        $this->showInternal = false;
        $this->refreshAll();
        $this->toastSuccess('Espacio reservado actualizado');
    }

    /** Abre el envío del enlace con el correo del último enlace o el propuesto (facturación o correo del cliente). */
    public function openInvitation(): void
    {
        Gate::authorize('inviteCustomer', $this->customer);
        $this->resetValidation('invitationEmail');
        $this->invitationEmail = (string) ($this->customer->openVersion?->latestInvitation()->value('email') ?? $this->customer->preferredContactEmail());
        $this->showInvitation = true;
    }

    /**
     * Envía el enlace (CustomerFormInvitations::invite): abre el formato del año si hace falta y anula el enlace
     * anterior. Un correo inválido queda en el campo; los demás errores como aviso.
     */
    public function sendInvitation(CustomerFormInvitations $invitations): void
    {
        Gate::authorize('inviteCustomer', $this->customer);
        $this->resetErrorBag('invitationEmail');

        try {
            $invitations->invite($this->customer, $this->invitationEmail, $this->actor());
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            isset($errors['email']) ? $this->addError('invitationEmail', $errors['email'][0]) : $this->toastError(collect($errors)->flatten()->first());

            return;
        }

        $this->showInvitation = false;
        $this->refreshAll();
        $this->toastSuccess('Enlace enviado a '.mb_strtolower(trim($this->invitationEmail)));
    }

    /** Anula el enlace vigente del Borrador (el cliente ya no puede entrar con él). */
    public function revokeInvitation(CustomerFormInvitations $invitations): void
    {
        Gate::authorize('inviteCustomer', $this->customer);

        $this->runWorkflow(function () use ($invitations): void {
            $invitation = $this->openVersion()->invitations()->whereNull('completed_at')->whereNull('revoked_at')->latest('id')->first()
                ?? throw ValidationException::withMessages(['invitation' => 'No hay un enlace vigente para anular.']);
            $invitations->revoke($invitation);
        }, 'Enlace anulado');
    }

    /** Reabre en Borrador el formato rechazado para corregirlo y volver a enviarlo. */
    public function correctRejected(CustomerWorkflow $workflow): void
    {
        Gate::authorize('correctRejected', $this->customer);
        $version = $this->customer->latestVersion ?? throw ValidationException::withMessages(['version' => 'El cliente no tiene formatos.']);
        $this->runWorkflow(fn () => $workflow->correctRejected($version), 'Formato reabierto en Borrador para corregirlo');
    }

    public function submit(CustomerWorkflow $workflow): void
    {
        Gate::authorize('submit', $this->customer);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->submit($this->openVersion(), $this->actor()), 'Formato enviado a verificación');
    }

    /** Valida la fecha de listas restrictivas antes de pedir la contraseña. */
    public function startVerification(): void
    {
        Gate::authorize('verify', $this->customer);
        $this->resetErrorBag('restrictiveListsCheckedOn');
        CustomerWorkflow::restrictiveListsDate($this->restrictiveListsCheckedOn);
        $this->openSignature('verify');
    }

    public function verify(CustomerWorkflow $workflow): void
    {
        Gate::authorize('verify', $this->customer);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->verify($this->openVersion(), $this->actor(), $this->notes(), $this->restrictiveListsCheckedOn), 'Información verificada');
    }

    public function certifyCompliance(CustomerWorkflow $workflow): void
    {
        Gate::authorize('certifyCompliance', $this->customer);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->certifyCompliance($this->openVersion(), $this->actor(), $this->notes()), 'Verificación de cumplimiento registrada');
    }

    /** Valida el acta (asociado) antes de pedir la contraseña de la aprobación. */
    public function startApproval(): void
    {
        Gate::authorize('approve', $this->customer);
        $this->validateMinutes();
        $this->openSignature('approve');
    }

    public function approve(CustomerWorkflow $workflow): void
    {
        Gate::authorize('approve', $this->customer);
        $this->ensureSignatureConfirmed();
        $this->runWorkflow(fn () => $workflow->approve($this->openVersion(), $this->actor(), $this->notes(), $this->minutes()), 'Formato aprobado');
    }

    public function openPhysicalApproval(): void
    {
        Gate::authorize('registerPhysicalApproval', $this->customer);
        $this->resetValidation(['approvalSignedOn', 'minutesNumber', 'minutesDate']);
        $this->approvalSignedOn = today()->toDateString();
        $this->showPhysicalApproval = true;
    }

    /** Registra la firma en papel de Gerencia (y el acta en un asociado): el formato queda aprobado. */
    public function registerPhysicalApproval(CustomerWorkflow $workflow): void
    {
        Gate::authorize('registerPhysicalApproval', $this->customer);
        $this->validateMinutes();
        $this->runWorkflow(function () use ($workflow): void {
            $workflow->registerPhysicalApproval($this->openVersion(), $this->actor(), $this->approvalSignedOn, $this->notes(), $this->minutes());
            $this->showPhysicalApproval = false;
        }, 'Aprobación de Gerencia registrada');
    }

    /** Rechaza el formato en revisión; el motivo es obligatorio (5 a 2000 caracteres). */
    public function reject(CustomerWorkflow $workflow): void
    {
        Gate::authorize('reject', $this->customer);
        $this->validate(['reviewNotes' => ['required', 'string', 'min:5', 'max:2000']], [], ['reviewNotes' => 'motivo del rechazo']);
        $this->runWorkflow(fn () => $workflow->reject($this->openVersion(), $this->actor(), trim($this->reviewNotes)), 'Formato rechazado');
    }

    public function returnToDraft(CustomerWorkflow $workflow): void
    {
        Gate::authorize('returnToDraft', $this->customer);
        $this->runWorkflow(fn () => $workflow->returnToDraft($this->openVersion()), 'Formato devuelto a Borrador');
    }

    /** PDF de una versión del cliente; la información financiera y PEP solo para quien puede verla. */
    public function downloadPdf(int $versionId): StreamedResponse
    {
        Gate::authorize('view', $this->customer);
        $version = CustomerVersion::query()->where('customer_id', $this->customerId)->with(CustomerVersionPdf::RELATIONS)->findOrFail($versionId);
        $content = CustomerVersionPdf::render($version, $this->canViewSensitive);

        return response()->streamDownload(fn () => print ($content), $version->pdfFileName());
    }

    /** El acta solo se exige cuando aprueba el Consejo (cliente asociado). */
    private function validateMinutes(): void
    {
        if (($this->approval['approver'] ?? null) === CustomerApprover::Council) {
            $this->validate(
                ['minutesNumber' => ['required', 'string', 'max:30'], 'minutesDate' => ['required', 'date', 'before_or_equal:today']],
                [], ['minutesNumber' => 'número del acta', 'minutesDate' => 'fecha del acta'],
            );
        }
    }

    /** @return array{number: string, date: string|null} */
    private function minutes(): array
    {
        return ['number' => $this->minutesNumber, 'date' => $this->minutesDate];
    }

    private function openVersion(): CustomerVersion
    {
        return Customer::query()->with('openVersion')->findOrFail($this->customerId)->openVersion
            ?? throw ValidationException::withMessages(['version' => 'El cliente no tiene un formato en trámite.']);
    }

    /** Observaciones sin espacios alrededor, recortadas a 2000 caracteres; vacías = null. */
    private function notes(): ?string
    {
        $notes = trim($this->reviewNotes);

        return $notes === '' ? null : mb_substr($notes, 0, 2000);
    }

    /** Ejecuta un paso del flujo: errores de negocio como aviso; otros se registran en el log con un mensaje genérico. */
    private function runWorkflow(\Closure $step, string $success): void
    {
        try {
            $step();
        } catch (ValidationException $exception) {
            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        } catch (\Throwable $e) {
            Log::error('customers.workflow_failed', ['customer' => $this->customerId, 'error' => $e->getMessage()]);
            $this->toastError('No se pudo completar la acción. Inténtalo de nuevo.');

            return;
        }

        $this->reset('reviewNotes', 'restrictiveListsCheckedOn', 'minutesNumber', 'minutesDate', 'approvalSignedOn');
        $this->refreshAll();
        $this->toastSuccess($success);
    }

    private function refreshAll(): void
    {
        unset($this->customer, $this->version, $this->versions, $this->editing, $this->approval);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Descarga un anexo de cualquier versión de este cliente (permiso de consulta). */
    public function downloadDocument(int $documentId): StreamedResponse
    {
        Gate::authorize('view', $this->customer);

        $document = CustomerDocument::query()
            ->whereHas('version', fn ($query) => $query->where('customer_id', $this->customerId))
            ->findOrFail($documentId);

        return Storage::disk(CustomerDocument::DISK)->download($document->path, $document->original_name);
    }

    // ── Líneas (trait EditsCustomerVersionLines) ─────────────────────────────────

    /** Modificar líneas exige update del cliente (formato en Borrador). */
    protected function authorizeLines(): void
    {
        Gate::authorize('update', Customer::query()->with('openVersion')->findOrFail($this->customerId));
    }

    /** Borrador del cliente (falla si ya no lo hay). */
    protected function linesVersion(): CustomerVersion
    {
        $version = $this->customer->openVersion;

        if ($version === null || ! $version->isDraft()) {
            throw ValidationException::withMessages(['version' => 'El formato ya no está en Borrador.']);
        }

        return $version;
    }

    /** Los anexos quedan a nombre del usuario interno. */
    protected function linesUploader(): ?User
    {
        return $this->actor();
    }

    protected function refreshLines(): void
    {
        unset($this->customer, $this->version);
    }
};
?>

@php
    $customer = $this->customer;
    $version = $this->version;
    $editing = $this->editing;
    $sensitive = $this->canViewSensitive;
    $money = fn ($value) => $value === null ? null : '$ '.number_format((float) $value, 0, ',', '.');
    $yesNo = fn (bool $value) => $value ? 'Sí' : 'No';
    $place = fn ($city, $department = null) => $city ? $city->name.($department ? ' ('.$department->name.')' : '') : null;
@endphp

<div>
    <x-document.header :title="$customer->name" icon="bi-person-lines-fill"
                       :subtitle="'Cliente · '.$customer->document_type->value.' '.$customer->identification.' · '.$customer->person_type->label()"
                       :status="$customer->trashed() ? 'Eliminado' : $customer->status->label()"
                       :status-class="$customer->trashed() ? 'bg-danger' : $customer->status->badgeClass()" :back="route('customers.index')">
        <x-slot:actions>
            @if ($version)
                <x-tooltip text="Descargar PDF del formato">
                    <button type="button" wire:click="downloadPdf({{ $version->id }})" class="btn btn-sm btn-outline-secondary" id="customer-show-pdf" aria-label="Descargar PDF">
                        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> PDF
                    </button>
                </x-tooltip>
            @endif
            @can('correctRejected', $customer)
                <button type="button" class="btn btn-sm btn-primary" id="customer-show-correct"
                        x-on:click="confirmAction({ title: 'Corregir formato', text: 'El formato rechazado vuelve a Borrador para corregirlo y enviarlo de nuevo.' }).then(() => $wire.correctRejected()).catch(() => {})">
                    <i class="bi bi-pencil" aria-hidden="true"></i> Corregir formato
                </button>
            @endcan
            @can('startUpdate', $customer)
                @php $startLabel = $customer->hasApprovedForm() ? 'Actualización anual' : 'Diligenciar formato'; @endphp
                <button type="button" class="btn btn-sm btn-primary" id="customer-show-start-update"
                        x-on:click="confirmAction({ title: @js($startLabel), text: @js($version ? 'Se creará una nueva versión en Borrador copiada de la última, sin la información financiera del año anterior.' : 'Se abrirá el formato en Borrador con los datos básicos del cliente.') }).then(() => $wire.startUpdate()).catch(() => {})">
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i> {{ $startLabel }}
                </button>
            @endcan
            @can('updateInternal', $customer)
                <button type="button" wire:click="openInternal" class="btn btn-sm btn-outline-secondary" id="customer-show-internal">
                    <i class="bi bi-building-lock" aria-hidden="true"></i> Editar espacio reservado
                </button>
            @endcan
            @can('inviteCustomer', $customer)
                <button type="button" wire:click="openInvitation" class="btn btn-sm btn-outline-primary" id="customer-show-invite">
                    <i class="bi bi-envelope-paper" aria-hidden="true"></i> Enviar enlace al cliente
                </button>
            @endcan
            @if ($editing)
                <button type="button" class="btn btn-sm btn-outline-primary" id="customer-show-edit"
                        wire:click="$dispatch('open-customer-edit', { customerId: {{ $customer->id }} })">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i> Editar formato
                </button>
            @endif
        </x-slot:actions>

        <x-document.section title="Espacio reservado de la empresa" icon="bi-building-lock">
            <x-document.field label="Asociado" :value="$yesNo($customer->is_associate)" />
            <x-document.field label="Vinculado por" :value="$customer->linked_by->label().($customer->linkerLabel() ? ' · '.$customer->linkerLabel() : '')" />
            <x-document.field label="Listado de precio" :value="$customer->price_list" />
            <x-document.field label="Canal" :value="$customer->channel?->label()" />
            <x-document.field label="Segmento comercial" :value="$customer->commercial_segment" />
            <x-document.field label="Fecha de vinculación" :value="$customer->linked_on?->format('d/m/Y')" />
            <x-document.field label="Nivel de riesgo">
                @if ($customer->risk_level)<span class="badge {{ $customer->risk_level->badgeClass() }}">{{ $customer->risk_level->label() }}</span>@endif
                @if ($customer->is_pep)<span class="badge bg-dark">PEP</span>@endif
            </x-document.field>
        </x-document.section>

        @if ($version)
            @php $form = CustomerVersion::form($version->person_type); @endphp
            <x-document.section :title="'Formato '.$form['code'].' v'.$form['version'].' · versión '.$version->number" icon="bi-file-earmark-person">
                <x-document.field label="Tipo de solicitud" :value="$version->request_type->label()" />
                <x-document.field label="Estado"><span class="badge {{ $version->status->badgeClass() }}" id="customer-version-status">{{ $version->status->label() }}</span></x-document.field>
                <x-document.field label="Registrado" :value="$version->created_at->format('d/m/Y')" />
                @if ($customer->next_update_on && $customer->current_version_id === $version->id)
                    <x-document.field label="Próxima actualización" :value="$customer->next_update_on->format('d/m/Y')" />
                @endif
                @if ($customer->legacyUpdates->isNotEmpty())
                    <x-document.field label="Años anteriores" :value="$customer->legacyUpdates->pluck('year')->sortDesc()->join(', ')" />
                @endif
            </x-document.section>

            <x-document.section title="Información del cliente" icon="bi-person-vcard">
                <x-document.field :label="$version->isNatural() ? 'País de residencia' : 'País de constitución'" :value="$version->country?->name" />
                <x-document.field label="Domicilio" :value="trim($version->address.' · '.$place($version->municipality, $version->department), ' ·')" />
                <x-document.field label="Teléfono" :value="$version->phone" />
                <x-document.field label="Correo" :value="$version->email" />
                <x-document.field label="CIIU" :value="$version->economicActivity?->label()" />
                @if ($version->isNatural())
                    <x-document.field label="Expedición del documento" :value="$version->document_issued_on?->format('d/m/Y')" />
                    <x-document.field label="Nacimiento" :value="trim($version->birth_date?->format('d/m/Y').' · '.$place($version->birthMunicipality, $version->birthDepartment), ' ·')" />
                    <x-document.field label="Nacionalidad" :value="$version->nationality?->name" />
                    <x-document.field label="Nivel de educación" :value="$version->education_level" />
                    <x-document.field label="Zona" :value="$version->residence_zone?->label()" />
                    <x-document.field label="Ocupación" :value="$version->occupation === 'Otro' ? $version->occupation_other : $version->occupation" />
                    <x-document.field label="Actividad (independientes)" :value="$version->independent_activity" />
                    <x-document.field label="Empresa donde labora" :value="$version->employer_name" />
                    <x-document.field label="Grupo de protección" :value="$version->protectionGroupsLabel() ?: ($version->protection_groups ? 'No aplica' : null)" />
                    @if ($version->minor_representative_name)
                        <x-document.field label="Representante del menor" :value="$version->minor_representative_name.' · '.$version->minor_representative_identification" />
                    @endif
                @else
                    <x-document.field label="Régimen tributario" :value="$version->tax_regime" />
                    <x-document.field label="Tipo de empresa" :value="$version->company_type" />
                    <x-document.field label="Representante legal" :value="trim($version->legal_representative_name.' · '.$version->legal_representative_document_type?->value.' '.$version->legal_representative_identification, ' ·')" />
                @endif
            </x-document.section>

            @if ($sensitive)
                <x-document.section title="Información financiera" icon="bi-cash-coin" id="customer-financial">
                    <x-document.field label="Ingresos mensuales" :value="$money($version->monthly_income)" />
                    <x-document.field label="Otros ingresos" :value="$money($version->other_income).($version->other_income_activity ? ' · '.$version->other_income_activity : '')" />
                    @unless ($version->isNatural())
                        <x-document.field label="Activos" :value="$money($version->total_assets)" />
                        <x-document.field label="Pasivos" :value="$money($version->total_liabilities)" />
                        <x-document.field label="Patrimonio" :value="$money($version->total_equity)" />
                    @endunless
                    <x-document.field label="Proceso de insolvencia" :value="$yesNo($version->in_insolvency)" />
                    <x-document.field label="Operaciones en moneda extranjera" :value="$version->foreign_currency_operations ? 'Sí · '.$version->foreign_currency_detail : 'No'" />
                    <x-document.field label="Cuentas en moneda extranjera" :value="$version->has_foreign_accounts ? 'Sí · '.$version->foreignAccountCountry?->name.' · '.$version->foreign_account_bank.' · '.$version->foreign_account_type : 'No'" />
                </x-document.section>

                <x-document.section title="Personas expuestas políticamente (PEP)" icon="bi-bank" id="customer-pep">
                    <x-document.field label="Administra recursos públicos" :value="$yesNo($version->manages_public_resources)" />
                    <x-document.field label="Es PEP" :value="$yesNo($version->declares_pep)" />
                    <x-document.field label="Tiene relación con un PEP" :value="$yesNo($version->has_pep_relationship)" />
                    @if ($version->public_office)
                        <x-document.field label="Cargo público" :value="$version->public_office.' · desde '.$version->pep_starts_on?->format('d/m/Y').' · '.($version->pep_ends_on?->format('d/m/Y') ? 'hasta '.$version->pep_ends_on->format('d/m/Y') : 'vigente')" />
                    @endif
                </x-document.section>
            @endif

            <x-document.section title="Pedidos y facturación electrónica" icon="bi-telephone">
                @forelse ($version->contacts as $contact)
                    <x-document.field :label="$contact->role->label()" :value="collect([$contact->name, $contact->job_title, $contact->email, $contact->phone])->filter()->join(' · ')" />
                @empty
                    <x-document.field label="Contactos" value="Sin contactos registrados" />
                @endforelse
                <x-document.field label="Recepción de pedidos" :value="$version->orders_reception_schedule" />
            </x-document.section>

            <x-document.section title="Declaraciones y autorizaciones" icon="bi-patch-check">
                @foreach (CustomerDeclarations::for($version->person_type) as $field => $declaration)
                    <x-document.field :label="$declaration['label']">
                        <span title="{{ $declaration['text'] }}">{{ $version->{$field} ? 'Acepta' : 'Sin aceptar' }}</span>
                    </x-document.field>
                @endforeach
            </x-document.section>
        @else
            {{-- Cliente de la carga inicial sin formato digital: datos básicos y años del sistema anterior. --}}
            <x-document.section title="Formato" icon="bi-file-earmark-person" id="customer-no-form">
                <x-document.field label="Estado" value="Sin formato digital" />
                <x-document.field label="Años actualizados" :value="$customer->legacyUpdates->pluck('year')->sortDesc()->join(', ') ?: 'Sin registro'" />
            </x-document.section>

            <x-document.section title="Datos básicos" icon="bi-person-vcard">
                <x-document.field label="Domicilio" :value="trim($customer->address.' · '.$place($customer->municipality, $customer->municipality?->parent), ' ·')" />
                <x-document.field label="Teléfono" :value="$customer->phone" />
                <x-document.field label="Correo" :value="$customer->email" />
            </x-document.section>
        @endif
    </x-document.header>

    @if ($version)
        @if ($version->isDraft() && $version->missingDeclarations() !== [])
            <div class="alert alert-info small mt-3 mb-0" id="customer-declarations-pending">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                Faltan declaraciones obligatorias por aceptar: se exigirán al enviar el formato a verificación.
            </div>
        @endif

        <div class="mt-3 d-grid gap-3">
            @unless ($version->isNatural())
                @include('sales::livewire.customers.partials.customer-shareholders', ['version' => $version, 'editing' => $editing])
            @endunless
            @if ($sensitive)
                @include('sales::livewire.customers.partials.customer-pep-relatives', [
                    'version' => $version, 'editing' => $editing,
                    'relationships' => CharacteristicOption::forCharacteristicCode(CustomerVersion::RELATIONSHIP_CHARACTERISTIC_CODE)->all(),
                ])
            @endif
            @include('sales::livewire.customers.partials.customer-documents', [
                'version' => $version, 'editing' => $editing,
                'documentTypes' => CharacteristicOption::forCharacteristicCode(CustomerDocument::TYPE_CHARACTERISTIC_CODE)->all(),
            ])
        </div>
    @endif

    @if ($version)
        @php
            $approval = $this->approval;
            $signature = fn ($at, $user, $position) => collect([$at?->format('d/m/Y'), $user?->fullName(), $position])->filter()->join(' · ');
            $can = fn (string $ability) => auth()->user()->can($ability, $customer);
            $canAct = collect(['submit', 'verify', 'certifyCompliance', 'approve', 'registerPhysicalApproval', 'reject', 'returnToDraft'])->contains($can);
        @endphp
        {{-- Enlace del cliente: estado del último enviado para esta versión. --}}
        @if ($invitation = $version->latestInvitation)
            @php $invitation->setRelation('version', $version); $invitationStatus = $invitation->status(); @endphp
            <div class="alert {{ $invitationStatus->alertClass() }} d-flex flex-wrap align-items-center gap-2 mt-3 mb-0" id="customer-invitation">
                <i class="bi {{ $invitationStatus === \Modules\Sales\App\Enums\CustomerInvitationStatus::Completed ? 'bi-patch-check' : 'bi-envelope-paper' }}" aria-hidden="true"></i>
                <div class="me-auto">
                    <strong>{{ $invitationStatus->label() }}</strong>
                    @if ($invitationStatus === \Modules\Sales\App\Enums\CustomerInvitationStatus::Completed)
                        el {{ $invitation->completed_at->format('d/m/Y H:i') }} (correo verificado {{ $invitation->email }}).
                        @if ($version->isDraft())
                            Revisa los datos, completa el espacio reservado y envíalo a verificación.
                        @endif
                    @else
                        · enviado a {{ $invitation->email }} el {{ $invitation->created_at->format('d/m/Y H:i') }}{{ $invitation->sender ? ' por '.$invitation->sender->fullName() : '' }}
                        @if ($invitationStatus->isUsable())
                            · vence el {{ $invitation->expires_at->format('d/m/Y') }}
                            @if ($invitation->opened_at) · abierto el {{ $invitation->opened_at->format('d/m/Y H:i') }} @endif
                        @endif
                    @endif
                </div>
                @if ($invitationStatus->isUsable() && auth()->user()->can('inviteCustomer', $customer))
                    <button type="button" class="btn btn-sm btn-outline-danger" id="customer-invitation-revoke"
                            x-on:click="confirmAction({ title: 'Anular enlace', text: 'El cliente ya no podrá entrar con el enlace enviado.' }).then(() => $wire.revokeInvitation()).catch(() => {})">
                        <i class="bi bi-x-circle" aria-hidden="true"></i> Anular enlace
                    </button>
                @endif
            </div>
        @endif

        <div class="card mt-3" id="customer-review">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-pen" aria-hidden="true"></i> Verificación y aprobación</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-7">
                        <ul class="list-group">
                            @if ($customerSignature = $version->signatureFor(\App\Enums\SignatureStep::CustomerSignature))
                                <li class="list-group-item" id="customer-signature">
                                    <strong>Firma del cliente:</strong>
                                    {{ collect([$customerSignature->signed_at->format('d/m/Y'), $customerSignature->signer_name, $customerSignature->signer_position])->filter()->join(' · ') }}
                                    @include('livewire.providers.partials.signature-code', ['electronic' => $customerSignature])
                                </li>
                            @endif
                            <li class="list-group-item">
                                <strong>Enviado a verificación:</strong>
                                {{ $version->submitted_at ? $signature($version->submitted_at, $version->submitter, $version->submitted_position) : 'Pendiente' }}
                                @include('livewire.providers.partials.signature-code', ['electronic' => $version->signatureFor(\App\Enums\SignatureStep::Submit)])
                            </li>
                            <li class="list-group-item">
                                <strong>Verificación:</strong>
                                {{ $version->verified_at ? $signature($version->verified_at, $version->verifier, $version->verified_position) : ($version->status === \Modules\Sales\App\Enums\CustomerVersionStatus::Approved ? 'Sin registro en el sistema (sistema anterior)' : 'Pendiente') }}
                                @include('livewire.providers.partials.signature-code', ['electronic' => $version->signatureFor(\App\Enums\SignatureStep::Verify)])
                                @if ($version->restrictive_lists_checked_on)
                                    <div class="small" id="customer-restrictive-lists">Consulta en listas restrictivas: {{ $version->restrictive_lists_checked_on->format('d/m/Y') }}</div>
                                @endif
                                @if ($version->verification_observations)<div class="small text-body-secondary">{{ $version->verification_observations }}</div>@endif
                            </li>
                            @if ($version->is_pep)
                                <li class="list-group-item">
                                    <strong>Oficial de cumplimiento:</strong>
                                    {{ $version->compliance_at ? $signature($version->compliance_at, $version->complianceOfficer, $version->compliance_position) : 'Pendiente ('.($this->complianceOfficerName ?? 'sin configurar en Datos de la empresa').')' }}
                                    @include('livewire.providers.partials.signature-code', ['electronic' => $version->signatureFor(\App\Enums\SignatureStep::Compliance)])
                                    @if ($version->compliance_observations)<div class="small text-body-secondary">{{ $version->compliance_observations }}</div>@endif
                                </li>
                            @endif
                            <li @class(['list-group-item', 'list-group-item-warning' => ! $version->isApprovalRegistered() && ! $approval['physical'] && $approval['names'] === [] && $version->status->isUnderReview()]) id="customer-approval-line">
                                <strong>Aprobación · {{ $approval['label'] }}:</strong>
                                @if ($version->isApprovalRegistered())
                                    {{ $signature($version->approval_signed_on, $version->approverUser, $version->approved_position) }}{{ $version->approval_in_system ? '' : ' (registró la firma física de Gerencia)' }}
                                    @include('livewire.providers.partials.signature-code', ['electronic' => $version->signatureFor(\App\Enums\SignatureStep::CustomerApproval)])
                                    @if ($version->council_minutes_number)
                                        <div class="small" id="customer-council-minutes">Acta del Consejo de Administración N.º {{ $version->council_minutes_number }} del {{ $version->council_minutes_date?->format('d/m/Y') }}</div>
                                    @endif
                                    @if ($version->approval_observations)<div class="small text-body-secondary">{{ $version->approval_observations }}</div>@endif
                                @elseif ($version->status === \Modules\Sales\App\Enums\CustomerVersionStatus::Approved)
                                    Sin registro en el sistema (sistema anterior)
                                @elseif ($approval['physical'])
                                    pendiente · Gerencia firma en papel y quien procesa clientes registra la firma{{ $approval['approver'] === CustomerApprover::Council ? ' con el número y la fecha del acta' : '' }}.
                                @elseif ($approval['names'] === [])
                                    pendiente
                                    <div class="small"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                                        El proceso que aprueba no tiene director ni reemplazo vigente. Asígnalo en Utilidades → Procesos.</div>
                                @else
                                    pendiente · {{ implode(', ', $approval['names']) }}
                                @endif
                            </li>
                            @if ($version->rejected_at)
                                <li @class(['list-group-item', 'list-group-item-danger' => $version->status === \Modules\Sales\App\Enums\CustomerVersionStatus::Rejected]) id="customer-rejection">
                                    <strong>{{ $version->status === \Modules\Sales\App\Enums\CustomerVersionStatus::Rejected ? 'Rechazado' : 'Rechazo anterior' }}:</strong>
                                    {{ $version->rejected_at->format('d/m/Y') }} · {{ $version->rejecter?->fullName() }}
                                    <div class="small">{{ $version->rejection_reason }}</div>
                                </li>
                            @endif
                        </ul>
                    </div>

                    <div class="col-lg-5">
                        @if ($canAct)
                            @if (! $version->isDraft())
                                <x-forms.textarea name="reviewNotes" id="customer-review-notes" label="Observaciones" rows="3"
                                                  hint="Obligatorias al rechazar; opcionales al firmar." />
                            @endif
                            @can('verify', $customer)
                                <div class="mt-2">
                                    <x-forms.input name="restrictiveListsCheckedOn" id="customer-restrictive-lists-checked-on" type="date"
                                                   label="Fecha de consulta en listas restrictivas" required :max="now()->toDateString()"
                                                   :hint="$version->isNatural() ? 'Consulta de la persona en listas restrictivas.' : 'Consulta del representante legal y los accionistas.'" />
                                </div>
                            @endcan
                            @if ($approval['approver'] === CustomerApprover::Council && $can('approve'))
                                <div class="row g-2 mt-1">
                                    <div class="col-md-6"><x-forms.input name="minutesNumber" id="customer-minutes-number" label="Número del acta" required /></div>
                                    <div class="col-md-6"><x-forms.input name="minutesDate" id="customer-minutes-date" type="date" label="Fecha del acta" required :max="now()->toDateString()" /></div>
                                </div>
                            @endif
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                @can('submit', $customer)
                                    <button type="button" wire:click="openSignature('submit')" wire:loading.attr="disabled" class="btn btn-primary" id="customer-submit">
                                        <i class="bi bi-send" aria-hidden="true"></i> Enviar a verificación
                                    </button>
                                @endcan
                                @can('verify', $customer)
                                    <button type="button" wire:click="startVerification" wire:loading.attr="disabled" class="btn btn-success" id="customer-verify">
                                        <i class="bi bi-check2-circle" aria-hidden="true"></i> Verificar
                                    </button>
                                @endcan
                                @can('certifyCompliance', $customer)
                                    <button type="button" wire:click="openSignature('certifyCompliance')" wire:loading.attr="disabled" class="btn btn-success" id="customer-compliance">
                                        <i class="bi bi-shield-check" aria-hidden="true"></i> Verificación de cumplimiento
                                    </button>
                                @endcan
                                @can('approve', $customer)
                                    <button type="button" wire:click="startApproval" wire:loading.attr="disabled" class="btn btn-success" id="customer-approve">
                                        <i class="bi bi-patch-check" aria-hidden="true"></i> Aprobar
                                    </button>
                                @endcan
                                @can('registerPhysicalApproval', $customer)
                                    <button type="button" wire:click="openPhysicalApproval" class="btn btn-outline-success" id="customer-physical-approval">
                                        <i class="bi bi-pen" aria-hidden="true"></i> Registrar firma de Gerencia
                                    </button>
                                @endcan
                                @can('reject', $customer)
                                    <button type="button" class="btn btn-outline-danger" id="customer-reject"
                                            x-on:click="confirmAction({ title: 'Rechazar formato', text: 'Escribe el motivo en Observaciones. Un cliente nuevo quedará Rechazado.' }).then(() => $wire.reject()).catch(() => {})">
                                        <i class="bi bi-x-circle" aria-hidden="true"></i> Rechazar
                                    </button>
                                @endcan
                                @can('returnToDraft', $customer)
                                    <button type="button" class="btn btn-outline-secondary" id="customer-return"
                                            x-on:click="confirmAction({ title: 'Devolver a Borrador', text: 'Se anularán las firmas de este formato.' }).then(() => $wire.returnToDraft()).catch(() => {})">
                                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Devolver a Borrador
                                    </button>
                                @endcan
                            </div>
                        @else
                            <p class="text-body-secondary small mb-0">
                                {{ $version->status->isUnderReview() || $version->isDraft() ? 'No tienes acciones pendientes en esta etapa ('.$version->status->label().').' : 'La versión '.$version->number.' está '.mb_strtolower($version->status->label()).'.' }}
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($this->versions->count() > 1)
        <div class="card mt-3" id="customer-versions">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-clock-history" aria-hidden="true"></i> Historial del formato</h5></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Versión</th><th>Año</th><th>Tipo</th><th>Estado</th><th>Aprobada</th><th class="text-end">PDF</th></tr></thead>
                    <tbody>
                        @foreach ($this->versions as $item)
                            <tr wire:key="customer-version-{{ $item->id }}">
                                <td>{{ $item->number }}</td>
                                <td>{{ $item->created_at->year }}</td>
                                <td>{{ $item->request_type->label() }}</td>
                                <td><span class="badge {{ $item->status->badgeClass() }}">{{ $item->status->label() }}</span></td>
                                <td>{{ $item->approved_at?->format('d/m/Y') }}</td>
                                <td class="text-end">
                                    <x-tooltip text="Descargar PDF de la versión {{ $item->number }}">
                                        <button type="button" wire:click="downloadPdf({{ $item->id }})" class="btn btn-table-icon" aria-label="Descargar PDF de la versión {{ $item->number }}">
                                            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                                        </button>
                                    </x-tooltip>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Firma electrónica con contraseña (SignsElectronically) --}}
    <x-signature-modal :step="$this->signatureLabel()" :warning="$this->signatureWarning()"
                       :document="$version?->signatureDescription()" :notes="$reviewNotes" />

    {{-- Firma física de Gerencia (PEP o asociado, modo "en físico"): con este registro el formato queda aprobado. --}}
    <x-modal wire-model="showPhysicalApproval" title="Registrar firma de Gerencia" subtitle="Aprobación en papel del formato del cliente" icon="bi-pen" size="md">
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <x-forms.input name="approvalSignedOn" id="customer-approval-signed-on" label="Fecha de la firma" type="date" required :max="now()->toDateString()" />
                </div>
                @if (($this->approval['approver'] ?? null) === CustomerApprover::Council)
                    <div class="col-md-6"><x-forms.input name="minutesNumber" id="customer-physical-minutes-number" label="Número del acta" required /></div>
                    <div class="col-md-6"><x-forms.input name="minutesDate" id="customer-physical-minutes-date" type="date" label="Fecha del acta" required :max="now()->toDateString()" /></div>
                @endif
                <div class="col-12">
                    <x-forms.textarea name="reviewNotes" id="customer-physical-notes" label="Observaciones" rows="3"
                                      hint="Adjunta el formato firmado en la sección Anexos (tipo Formato de vinculación firmado)." />
                </div>
            </div>
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="registerPhysicalApproval" submit-label="Registrar aprobación" />
        </x-slot:footer>
    </x-modal>

    {{-- Espacio reservado de la empresa: se corrige con el formato en cualquier estado (no es parte de lo firmado). --}}
    <x-modal wire-model="showInternal" title="Editar espacio reservado" subtitle="Uso exclusivo de la empresa" icon="bi-building-lock" size="lg">
        <div class="modal-body">
            @if ($showInternal)
                @php $internalCustomer = $this->customer; @endphp
                <div class="row g-3">
                    <div class="col-12">
                        <x-forms.checkbox name="internalForm.is_associate" id="customer-internal-is-associate" label="Es asociado de la cooperativa"
                                          info="Todo asociado es PEP (riesgo alto) y lo aprueba el Consejo de Administración por acta. Con el formato en revisión no se cambia: devuélvelo primero a Borrador." />
                    </div>
                    <div class="col-md-6">
                        <x-forms.select name="internalForm.linked_by" id="customer-internal-linked-by" label="Cliente vinculado por" required
                                        :options="\Modules\Sales\App\Enums\CustomerLinkedBy::options()" model-modifier="live" />
                    </div>
                    <div class="col-md-6">
                        @if ($internalForm->requiresSeller())
                            <x-forms.searchable-select name="internalForm.seller_id" id="customer-internal-seller" label="Vendedor" required
                                                       :options="Customer::sellerOptions($internalCustomer->seller_id)" placeholder="Seleccione"
                                                       hint="Recibe el aviso cuando el cliente firma por el enlace." />
                        @else
                            <x-forms.input name="internalForm.linker_name" id="customer-internal-linker-name" label="Funcionario que vincula" />
                        @endif
                    </div>
                    <div class="col-md-4">
                        <x-forms.select name="internalForm.price_list" id="customer-internal-price-list" label="Listado de precio" required
                                        :options="Customer::priceListOptions($internalCustomer->price_list)" placeholder="Seleccione" />
                    </div>
                    <div class="col-md-4">
                        <x-forms.select name="internalForm.channel" id="customer-internal-channel" label="Canal" required
                                        :options="\Modules\Sales\App\Enums\CustomerChannel::options()" placeholder="Seleccione" />
                    </div>
                    <div class="col-md-4">
                        <x-forms.select name="internalForm.commercial_segment" id="customer-internal-segment" label="Segmento comercial" required
                                        :options="Customer::segmentOptions($internalCustomer->commercial_segment)" placeholder="Seleccione" />
                    </div>
                </div>
            @endif
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="saveInternal" />
        </x-slot:footer>
    </x-modal>

    {{-- Envío del enlace para que el cliente diligencie y firme su formato sin usuario (fase 3). --}}
    <x-modal wire-model="showInvitation" title="Enviar enlace al cliente" subtitle="Diligencia y firma del formato sin usuario" icon="bi-envelope-paper" size="md">
        <div class="modal-body">
            <p class="small">
                El cliente recibirá un enlace (vigente {{ \Modules\Sales\App\Models\CustomerFormInvitation::VALIDITY_DAYS }} días) para diligenciar el formato,
                cargar los anexos y firmarlo con un código que le llega a este correo. Si no hay un formato en Borrador, se abre el del año.
                El espacio reservado de la empresa no se le muestra. Un enlace nuevo anula el anterior.
            </p>
            <x-forms.input name="invitationEmail" id="customer-invitation-email" label="Correo del cliente" type="email" required
                           hint="Por defecto, el del contacto de facturación electrónica o el correo del cliente." />
        </div>
        <x-slot:footer>
            <x-forms.modal-actions submit="sendInvitation" submit-label="Enviar enlace" submit-icon="bi-send" />
        </x-slot:footer>
    </x-modal>

    <livewire:sales::customers.customer-form-modal />
</div>

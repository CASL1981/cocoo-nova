<?php

use App\Livewire\Concerns\Notifies;
use App\Models\CharacteristicOption;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Modules\Sales\App\Actions\ManageCustomerVersionLines;
use Modules\Sales\App\Livewire\Forms\CustomerDocumentForm;
use Modules\Sales\App\Livewire\Forms\CustomerPepRelativeForm;
use Modules\Sales\App\Livewire\Forms\CustomerShareholderForm;
use Modules\Sales\App\Models\Customer;
use Modules\Sales\App\Models\CustomerDocument;
use Modules\Sales\App\Models\CustomerVersion;
use Modules\Sales\App\Support\CustomerDeclarations;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ventas → Clientes → detalle (ruta customers.show): datos del cliente, espacio reservado de la empresa y el formato
 * de su versión de trabajo (la abierta o, si no hay, la vigente), con sus líneas: accionistas (jurídica), grupo
 * familiar PEP y anexos. Las líneas solo se modifican en Borrador y con permiso de editar (CustomerPolicy::update).
 * La información financiera y PEP solo se muestra con customers-process (viewSensitive).
 */
new #[Layout('layouts.app')] #[Title('Cliente')] class extends Component
{
    use Notifies, WithFileUploads;

    #[Locked]
    public int $customerId;

    public CustomerShareholderForm $shareholderForm;

    public CustomerPepRelativeForm $relativeForm;

    public CustomerDocumentForm $documentForm;

    public function mount(int $customer): void
    {
        $this->customerId = Customer::withTrashed()->findOrFail($customer)->id;
        Gate::authorize('view', $this->customer);
    }

    #[Computed]
    public function customer(): Customer
    {
        return Customer::withTrashed()->with(['municipality.parent', 'openVersion', 'legacyUpdates'])->findOrFail($this->customerId);
    }

    /** Versión que se muestra: la abierta (Borrador o en revisión) o, si no hay, la vigente. */
    #[Computed]
    public function version(): ?CustomerVersion
    {
        $customer = $this->customer;
        $id = $customer->openVersion?->id ?? $customer->current_version_id;

        return $id === null ? null : CustomerVersion::query()->with([
            'contacts', 'shareholders', 'pepRelatives', 'documents.uploader', 'municipality', 'department', 'country', 'nationality',
            'birthDepartment', 'birthMunicipality', 'foreignAccountCountry', 'economicActivity',
        ])->find($id);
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
        unset($this->customer, $this->version, $this->editing);
    }

    /** Al dejar de ser NIT se descarta el representante legal del accionista. */
    public function updatedShareholderFormDocumentType(): void
    {
        if (! $this->shareholderForm->requiresLegalRepresentative()) {
            $this->shareholderForm->legal_representative_name = null;
            $this->shareholderForm->legal_representative_identification = null;
        }
    }

    public function addShareholder(ManageCustomerVersionLines $lines): void
    {
        $data = $this->authorizedLine(fn () => $this->shareholderForm->payload());
        $this->runLine(function () use ($lines, $data): void {
            $lines->addShareholder($this->draft(), $data);
            $this->shareholderForm->reset();
        }, 'shareholderForm');
    }

    public function removeShareholder(int $shareholderId, ManageCustomerVersionLines $lines): void
    {
        $this->authorizedLine(fn () => null);
        $this->runLine(fn () => $lines->removeShareholder($this->draft()->shareholders()->findOrFail($shareholderId)));
    }

    public function addRelative(ManageCustomerVersionLines $lines): void
    {
        $data = $this->authorizedLine(fn () => $this->relativeForm->payload());
        $this->runLine(function () use ($lines, $data): void {
            $lines->addPepRelative($this->draft(), $data);
            $this->relativeForm->reset();
        }, 'relativeForm');
    }

    public function removeRelative(int $relativeId, ManageCustomerVersionLines $lines): void
    {
        $this->authorizedLine(fn () => null);
        $this->runLine(fn () => $lines->removePepRelative($this->draft()->pepRelatives()->findOrFail($relativeId)));
    }

    public function addDocument(ManageCustomerVersionLines $lines): void
    {
        $data = $this->authorizedLine(fn () => $this->documentForm->payload());
        $file = $this->documentForm->file;

        if ($file === null) {
            return;
        }

        $this->runLine(function () use ($lines, $data, $file): void {
            $lines->addDocument($this->draft(), $data, $file, Auth::user());
            $this->documentForm->reset();
        }, 'documentForm');
    }

    public function removeDocument(int $documentId, ManageCustomerVersionLines $lines): void
    {
        $this->authorizedLine(fn () => null);
        $this->runLine(fn () => $lines->removeDocument($this->draft()->documents()->findOrFail($documentId)));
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

    /**
     * Autoriza modificar las líneas (update del cliente: formato en Borrador) y luego valida el formulario de la línea.
     *
     * @template T
     *
     * @param  \Closure(): T  $validate
     * @return T
     */
    private function authorizedLine(\Closure $validate): mixed
    {
        Gate::authorize('update', Customer::query()->with('openVersion')->findOrFail($this->customerId));

        return $validate();
    }

    /** Borrador del cliente (falla si ya no lo hay). */
    private function draft(): CustomerVersion
    {
        $version = $this->customer->openVersion;

        if ($version === null || ! $version->isDraft()) {
            throw ValidationException::withMessages(['version' => 'El formato ya no está en Borrador.']);
        }

        return $version;
    }

    /** Ejecuta un cambio de línea; los errores de negocio van al formulario de la línea y como aviso. */
    private function runLine(\Closure $change, ?string $formName = null): void
    {
        try {
            $change();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($formName && ! str_contains($field, '.') ? "{$formName}.{$field}" : $field, $messages[0]);
            }

            $this->toastError(collect($exception->errors())->flatten()->first());

            return;
        }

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
            @if ($editing)
                <button type="button" class="btn btn-sm btn-outline-primary" id="customer-show-edit"
                        wire:click="$dispatch('open-customer-edit', { customerId: {{ $customer->id }} })">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i> Editar formato
                </button>
            @endif
        </x-slot:actions>

        <x-document.section title="Espacio reservado de la empresa" icon="bi-building-lock">
            <x-document.field label="Asociado" :value="$yesNo($customer->is_associate)" />
            <x-document.field label="Vinculado por" :value="$customer->linked_by->label().($customer->linker_name ? ' · '.$customer->linker_name : '')" />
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

    <livewire:sales::customers.customer-form-modal />
</div>

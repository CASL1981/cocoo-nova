{{--
    Página pública del cliente (Modules\Sales\App\Livewire\Customers\CustomerPortal): diligencia y firma de su formato
    de vinculación sin usuario (fase 3, 2026-12-22). Estados: enlace no válido → firmado en esta visita → enlace que ya
    no sirve → confirmar identidad con el código → formulario, líneas y "Firmar y enviar".
--}}
@use('App\Enums\PersonType')
@use('Modules\Sales\App\Actions\CustomerFormInvitations')
@use('Modules\Sales\App\Enums\CustomerInvitationStatus')
@use('Modules\Sales\App\Enums\CustomerRequestType')
@use('Modules\Sales\App\Models\CustomerFormInvitation')
@use('Modules\Sales\App\Models\CustomerVersion')

@php
    $invitation = $this->invitation;
    $company = app(\App\Settings\CompanySettings::class);
@endphp

<div class="portal">
    @if ($invitation === null)
        <div class="card portal-card" id="portal-invalid">
            <div class="card-body text-center py-5">
                <i class="bi bi-link-45deg portal-state-icon text-danger" aria-hidden="true"></i>
                <h4 class="mt-3">Enlace no válido</h4>
                <p class="text-body-secondary mb-0">Revisa que hayas copiado la dirección completa del correo o solicita un enlace nuevo a {{ $company->legal_name }}.</p>
            </div>
        </div>
    @elseif ($signed)
        <div class="card portal-card" id="portal-signed">
            <div class="card-body text-center py-5">
                <i class="bi bi-patch-check portal-state-icon text-success" aria-hidden="true"></i>
                <h4 class="mt-3">¡Gracias! Firmaste y enviaste tu formato</h4>
                <p class="text-body-secondary mb-0">{{ $company->legal_name }} revisará la información. Si necesitamos algo más, te escribiremos.</p>
            </div>
        </div>
    @elseif (! $invitation->isUsable())
        @php $status = $invitation->status(); @endphp
        <div class="card portal-card" id="portal-unavailable">
            <div class="card-body text-center py-5">
                <i class="bi {{ $status === CustomerInvitationStatus::Completed ? 'bi-patch-check text-success' : 'bi-hourglass-bottom text-warning' }} portal-state-icon" aria-hidden="true"></i>
                @if ($status === CustomerInvitationStatus::Completed)
                    <h4 class="mt-3">Este formato ya fue firmado</h4>
                    <p class="text-body-secondary mb-0">Lo firmaste el {{ $invitation->completed_at->format('d/m/Y \a \l\a\s H:i') }}. El enlace ya no se puede usar.</p>
                @else
                    <h4 class="mt-3">Este enlace ya no está disponible</h4>
                    <p class="text-body-secondary mb-0">Venció o fue reemplazado por uno nuevo. Solicita otro enlace a {{ $company->legal_name }}.</p>
                @endif
            </div>
        </div>
    @elseif (! $this->verified)
        @php $formCode = CustomerVersion::form($invitation->version->person_type)['code']; @endphp
        {{-- Confirmación de identidad con el código enviado al correo del enlace. --}}
        <div class="card portal-card portal-code-card" id="portal-code">
            <div class="card-body p-4">
                <h4 class="mb-1"><i class="bi bi-shield-lock" aria-hidden="true"></i>
                    {{ $invitation->version->request_type === CustomerRequestType::Linkage ? 'Vinculación como cliente' : 'Actualización de datos de cliente' }} · {{ $formCode }}</h4>
                <p class="text-body-secondary">{{ $invitation->version->name }}</p>
                <p>
                    Para proteger tu información te enviaremos un código de verificación de 6 dígitos al correo
                    <strong>{{ $invitation->maskedEmail() }}</strong>.
                </p>

                @if (! $codeSent)
                    <button type="button" wire:click="requestCode" class="btn btn-primary" id="portal-request-code" wire:loading.attr="disabled" wire:target="requestCode">
                        <i class="bi bi-envelope" aria-hidden="true"></i> Enviarme el código
                    </button>
                    @error('code')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                @else
                    <form wire:submit="confirmCode" class="row g-3 align-items-end">
                        <div class="col-sm-6">
                            <x-forms.input name="code" id="portal-code-input" label="Código de verificación" required inputmode="numeric"
                                           maxlength="6" autocomplete="one-time-code" :hint="'Vence en '.CustomerFormInvitation::CODE_MINUTES.' minutos.'" />
                        </div>
                        <div class="col-sm-6 d-flex gap-2 pb-sm-4">
                            <button type="submit" class="btn btn-primary" id="portal-confirm-code" wire:loading.attr="disabled" wire:target="confirmCode">
                                <i class="bi bi-check2" aria-hidden="true"></i> Continuar
                            </button>
                            <button type="button" wire:click="requestCode" class="btn btn-outline-secondary" wire:loading.attr="disabled" wire:target="requestCode">
                                Reenviar código
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @else
        @php
            $version = $this->version;
            $legal = $version->person_type === PersonType::Legal;
            $options = $this->lineOptions;
        @endphp
        <div class="card portal-card" id="portal-intro">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div class="me-auto">
                        <h4 class="mb-1">{{ $version->name }}</h4>
                        <div class="text-body-secondary">{{ $version->document_type->value }} {{ $version->identification }} · {{ $version->person_type->label() }} ·
                            {{ CustomerVersion::form($version->person_type)['code'] }} {{ now()->year }}</div>
                    </div>
                    <span class="badge bg-info-subtle text-info-emphasis">El enlace vence el {{ $invitation->expires_at->format('d/m/Y') }}</span>
                </div>
                <ol class="portal-steps mt-3 mb-0">
                    @if ($version->request_type === CustomerRequestType::Linkage)
                        <li>Diligencia todos los datos del formulario: es tu primer formato de vinculación con nosotros.</li>
                    @else
                        <li>Revisa los datos que trae el formulario y actualiza lo que cambió.</li>
                    @endif
                    <li>Diligencia la <strong>información financiera</strong> del año y acepta las declaraciones obligatorias.</li>
                    <li>Revisa {{ $legal ? 'los accionistas, ' : '' }}el grupo familiar PEP y carga los anexos (la cámara de comercio en PDF, con su fecha).</li>
                    <li>Pulsa <strong>Firmar y enviar</strong>: te llegará un código para firmar
                        {{ $legal ? 'con los datos del representante legal' : 'con tus datos' }}.</li>
                </ol>
            </div>
        </div>

        <div class="card portal-card">
            <div class="card-body">
                @include('sales::livewire.customers.partials.customer-form-fields', ['portal' => true])
            </div>
        </div>

        @if ($legal)
            @include('sales::livewire.customers.partials.customer-shareholders', ['version' => $version, 'editing' => true])
        @endif
        @include('sales::livewire.customers.partials.customer-pep-relatives', ['version' => $version, 'editing' => true, 'relationships' => $options['relationships']])
        @include('sales::livewire.customers.partials.customer-documents', ['version' => $version, 'editing' => true, 'documentTypes' => $options['documentTypes']])

        {{-- Barra fija de acciones: guardar y volver después, o firmar y enviar. --}}
        <div class="portal-actions">
            <span class="text-body-secondary small me-auto d-none d-md-inline">Puedes guardar y volver con el mismo enlace mientras no firmes.</span>
            <button type="button" wire:click="save" class="btn btn-outline-primary" id="portal-save" wire:loading.attr="disabled" wire:target="save">
                <i class="bi bi-floppy" aria-hidden="true"></i> Guardar
            </button>
            <button type="button" wire:click="startSigning" class="btn btn-primary" id="portal-sign" wire:loading.attr="disabled" wire:target="startSigning">
                <span wire:loading.remove wire:target="startSigning"><i class="bi bi-pen" aria-hidden="true"></i></span>
                <span wire:loading wire:target="startSigning" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                Firmar y enviar
            </button>
        </div>

        {{-- Firma: código nuevo enviado al correo del enlace. --}}
        @php [$signerName, $signerIdentification, $signerPosition] = CustomerFormInvitations::signer($version); @endphp
        <x-modal wire-model="showSignature" title="Firmar el formato" subtitle="Firma electrónica (Ley 527 de 1999)" icon="bi-pen" size="md">
            <div class="modal-body">
                <div class="portal-signer mb-3" id="portal-signer">
                    <div class="small text-body-secondary">Firmante{{ $signerPosition ? ' · '.$signerPosition : '' }}</div>
                    <div class="fw-semibold">{{ $signerName }}</div>
                    <div class="small">Identificación {{ $signerIdentification }}</div>
                </div>
                <p class="small">
                    Te enviamos un código a <strong>{{ $invitation->maskedEmail() }}</strong>. Al digitarlo firmas electrónicamente el formato y declaras
                    que la información es veraz. Después de firmar no podrás modificarlo desde este enlace.
                </p>
                <x-forms.input name="signatureCode" id="portal-signature-code" label="Código de firma" required inputmode="numeric" maxlength="6"
                               autocomplete="one-time-code" />
            </div>
            <x-slot:footer>
                <x-forms.modal-actions submit="confirmSignature" submit-label="Firmar" submit-icon="bi-pen" />
            </x-slot:footer>
        </x-modal>
    @endif
</div>

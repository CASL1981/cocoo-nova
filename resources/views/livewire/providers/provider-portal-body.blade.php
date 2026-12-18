{{--
    Página pública del proveedor (App\Livewire\Providers\ProviderPortal): actualización y firma del FO-300-01 sin
    usuario (2026-12-11). Estados: enlace no válido → firmado en esta visita → enlace que ya no sirve → confirmar
    identidad con el código → formulario, líneas y "Firmar y enviar".
--}}
@use('App\Actions\Providers\ProviderFormInvitations')
@use('App\Enums\PersonType')
@use('App\Enums\ProviderInvitationStatus')
@use('App\Enums\ProviderRequestType')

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
                <h4 class="mt-3">¡Gracias! Firmaste y enviaste el FO-300-01</h4>
                <p class="text-body-secondary mb-0">{{ $company->legal_name }} revisará la información. Si necesitamos algo más, te escribiremos.</p>
            </div>
        </div>
    @elseif (! $invitation->isUsable())
        @php $status = $invitation->status(); @endphp
        <div class="card portal-card" id="portal-unavailable">
            <div class="card-body text-center py-5">
                <i class="bi {{ $status === ProviderInvitationStatus::Completed ? 'bi-patch-check text-success' : 'bi-hourglass-bottom text-warning' }} portal-state-icon" aria-hidden="true"></i>
                @if ($status === ProviderInvitationStatus::Completed)
                    <h4 class="mt-3">Este formato ya fue firmado</h4>
                    <p class="text-body-secondary mb-0">Lo firmaste el {{ $invitation->completed_at->format('d/m/Y \a \l\a\s H:i') }}. El enlace ya no se puede usar.</p>
                @else
                    <h4 class="mt-3">Este enlace ya no está disponible</h4>
                    <p class="text-body-secondary mb-0">Venció o fue reemplazado por uno nuevo. Solicita otro enlace a {{ $company->legal_name }}.</p>
                @endif
            </div>
        </div>
    @elseif (! $this->verified)
        {{-- Confirmación de identidad con el código enviado al correo del enlace. --}}
        <div class="card portal-card portal-code-card" id="portal-code">
            <div class="card-body p-4">
                <h4 class="mb-1"><i class="bi bi-shield-lock" aria-hidden="true"></i>
                    {{ $invitation->version->request_type === ProviderRequestType::Linkage ? 'Vinculación como proveedor · FO-300-01' : 'Actualización del FO-300-01' }}</h4>
                <p class="text-body-secondary">{{ $invitation->version->name }}</p>
                <p>
                    Para proteger la información del proveedor te enviaremos un código de verificación de 6 dígitos al correo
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
                                           maxlength="6" autocomplete="one-time-code" :hint="'Vence en '.\App\Models\ProviderFormInvitation::CODE_MINUTES.' minutos.'" />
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
        @php $version = $this->version; @endphp
        <div class="card portal-card" id="portal-intro">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-start gap-2">
                    <div class="me-auto">
                        <h4 class="mb-1">{{ $version->name }}</h4>
                        <div class="text-body-secondary">{{ $version->document_type->value }} {{ $version->identification }} · {{ $version->person_type->label() }} ·
                            FO-300-01 {{ now()->year }}</div>
                    </div>
                    <span class="badge bg-info-subtle text-info-emphasis">El enlace vence el {{ $invitation->expires_at->format('d/m/Y') }}</span>
                </div>
                <ol class="portal-steps mt-3 mb-0">
                    @if ($version->request_type === ProviderRequestType::Linkage)
                        <li>Diligencia todos los datos del formulario: es tu primer FO-300-01 con nosotros.</li>
                    @else
                        <li>Revisa los datos que trae el formulario del año anterior y actualiza lo que cambió.</li>
                    @endif
                    <li>Diligencia la <strong>información financiera</strong> del año y acepta las declaraciones obligatorias.</li>
                    <li>Revisa accionistas, familiares PEP y carga los anexos (cámara de comercio y RUT en PDF, con su fecha).</li>
                    <li>Pulsa <strong>Firmar y enviar</strong>: te llegará un código para firmar
                        {{ $version->person_type === PersonType::Legal ? 'con los datos del representante legal' : 'con tus datos' }}.</li>
                </ol>
            </div>
        </div>

        <div class="card portal-card">
            <div class="card-body">
                @include('livewire.providers.partials.provider-form-fields', ['portal' => true])
            </div>
        </div>

        @php $options = $this->lineOptions; @endphp
        @if ($version->person_type === PersonType::Legal)
            @include('livewire.providers.partials.provider-shareholders', ['version' => $version, 'editing' => true, 'options' => $options])
        @endif
        @include('livewire.providers.partials.provider-pep-relatives', ['version' => $version, 'editing' => true, 'options' => $options])
        @include('livewire.providers.partials.provider-documents', ['version' => $version, 'editing' => true, 'options' => $options])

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
        @php [$signerName, $signerIdentification, $signerPosition] = ProviderFormInvitations::signer($version); @endphp
        <x-modal wire-model="showSignature" title="Firmar el FO-300-01" subtitle="Firma electrónica (Ley 527 de 1999)" icon="bi-pen" size="md">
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

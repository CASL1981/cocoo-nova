{{--
    Modal de firma electrónica (trait SignsElectronically): muestra qué se firma y quién firma, y pide
    la contraseña del usuario. Enter o "Firmar" llama a confirmSignature(); la pantalla no se recarga.

    Uso: <x-signature-modal :step="$this->signatureLabel()" :warning="$this->signatureWarning()" :document="..." :notes="$reviewNotes" />
--}}
@props([
    'step' => '',        // Paso que se firma (ej. Verificación de la información).
    'warning' => null,   // Aviso del paso (ej. el borrador no podrá editarse).
    'document' => '',    // Documento firmado (ej. FO-300-37 · ACME SAS · versión 1).
    'notes' => null,     // Observaciones que acompañan la firma, si las hay.
])

@php $signer = auth()->user(); @endphp

<x-modal wire-model="showSignature" title="Firmar electrónicamente" :subtitle="$step" icon="bi-pen" size="md">
    <form wire:submit="confirmSignature" class="modal-body signature-modal">
        <dl class="signature-summary">
            <dt>Documento</dt>
            <dd>{{ $document }}</dd>
            <dt>Firmante</dt>
            <dd>
                {{ $signer?->fullName() }} · CC {{ $signer?->identification }}
                @if ($signer?->positionName())
                    <br><span class="text-body-secondary">{{ $signer->positionName() }}</span>
                @endif
            </dd>
            @if (filled($notes))
                <dt>Observaciones</dt>
                <dd class="text-break">{{ $notes }}</dd>
            @endif
        </dl>

        @if ($warning)
            <div class="alert alert-warning py-2 small mb-3">
                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $warning }}
            </div>
        @endif

        <x-forms.input name="signaturePassword" id="signature-password" type="password" label="Tu contraseña" required
                       autocomplete="current-password" hint="Confirma tu identidad. La contraseña se pide en cada firma." />

        <p class="signature-legal">
            Al firmar declaras que revisaste el documento. La firma queda registrada con tu nombre, cargo, fecha y hora,
            y un código de verificación, con la misma validez de la firma manuscrita (Ley 527 de 1999 y Decreto 2364 de 2012).
        </p>
        {{-- Enter en la contraseña envía el formulario. --}}
        <button type="submit" class="d-none" aria-hidden="true" tabindex="-1"></button>
    </form>

    <x-slot:footer>
        <x-forms.modal-actions submit="confirmSignature" submit-label="Firmar" submit-icon="bi-pen" />
    </x-slot:footer>
</x-modal>

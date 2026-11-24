<?php

use App\Models\ElectronicSignature;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Verificar una firma electrónica por el código impreso en el PDF (ej. F3K9-7QPM). Abierta a todo
 * usuario autenticado: muestra quién firmó, qué paso, cuándo y si el documento conserva el contenido
 * firmado. No muestra datos del formulario.
 */
new #[Layout('layouts.app')] #[Title('Verificar firma electrónica')] class extends Component
{
    #[Url]
    public string $code = '';

    /** Código en el formato del sistema: mayúsculas, sin espacios y con el guion en la mitad. */
    private function normalizedCode(): string
    {
        $plain = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($this->code)) ?? '';

        return strlen($plain) === 8 ? substr($plain, 0, 4).'-'.substr($plain, 4) : $plain;
    }

    #[Computed]
    public function signature(): ?ElectronicSignature
    {
        $code = $this->normalizedCode();

        return $code === '' ? null : ElectronicSignature::query()->with('signable')->where('verification_code', $code)->first();
    }

    public function verify(): void
    {
        $this->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código de verificación']);
        $this->code = $this->normalizedCode();
        unset($this->signature);
    }
};
?>

<div>
    <div class="row justify-content-center">
        <div class="col-xl-7 col-lg-9">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-patch-check" aria-hidden="true"></i> Verificar firma electrónica</h5>
                </div>
                <div class="card-body">
                    <p class="text-body-secondary">
                        Escribe el código de verificación que aparece en el sello de la firma del PDF (por ejemplo F3K9-7QPM).
                    </p>
                    <form wire:submit="verify" class="row g-2 align-items-start">
                        <div class="col-sm-8">
                            <x-forms.input name="code" id="signature-code" label="Código de verificación" required autocomplete="off" />
                        </div>
                        <div class="col-sm-4 document-entry-actions">
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="verify">
                                <i class="bi bi-search" aria-hidden="true"></i> Verificar
                            </button>
                        </div>
                    </form>

                    @if ($code !== '' && ! $errors->has('code'))
                        @php $signature = $this->signature; @endphp
                        <div class="mt-4" id="signature-result">
                            @if (! $signature)
                                <div class="alert alert-danger mb-0">
                                    <i class="bi bi-x-octagon me-1" aria-hidden="true"></i>
                                    No existe una firma con el código <strong>{{ $code }}</strong>. Revisa que esté bien escrito.
                                </div>
                            @else
                                @php $intact = $signature->matchesDocument(); @endphp
                                @if ($signature->isVoided())
                                    <div class="alert alert-warning">
                                        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                                        La firma existió pero <strong>fue anulada</strong> el {{ $signature->voided_at->format('d/m/Y H:i') }}
                                        porque el documento volvió a Borrador.
                                    </div>
                                @elseif ($intact)
                                    <div class="alert alert-success">
                                        <i class="bi bi-patch-check-fill me-1" aria-hidden="true"></i>
                                        <strong>Firma válida.</strong> El documento conserva el contenido que se firmó.
                                    </div>
                                @else
                                    <div class="alert alert-danger">
                                        <i class="bi bi-exclamation-octagon me-1" aria-hidden="true"></i>
                                        La firma existe, pero <strong>el documento cambió después de firmarse</strong>.
                                    </div>
                                @endif
                                <dl class="signature-summary mb-0">
                                    <dt>Documento</dt><dd>{{ $signature->signable?->signatureDescription() ?? 'Documento no disponible' }}</dd>
                                    <dt>Paso firmado</dt><dd>{{ $signature->step->label() }}</dd>
                                    <dt>Firmante</dt><dd>{{ $signature->signer_name }} · CC {{ $signature->signer_identification }}</dd>
                                    <dt>Cargo</dt><dd>{{ $signature->signer_position ?? 'Sin cargo registrado' }}</dd>
                                    <dt>Fecha y hora</dt><dd>{{ $signature->signed_at->format('d/m/Y H:i:s') }}</dd>
                                    <dt>Huella SHA-256</dt><dd class="text-break font-monospace small">{{ $signature->document_hash }}</dd>
                                </dl>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<?php

use App\Models\ElectronicSignature;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Verificar una firma electrónica por el código impreso en el PDF (ej. F3K9-7QPM). Abierta a todo
 * usuario autenticado: muestra quién firmó, qué paso, cuándo y si el documento conserva el contenido
 * firmado. No muestra datos del formulario.
 *
 * Ruta signatures.verify (menú del perfil), sin permiso de rol. Resultado posible: firma
 * válida, anulada (voided_at, al devolver el documento a Borrador) o documento cambiado
 * (la huella SHA-256 actual de signatureContent() ya no coincide con la guardada).
 */
new #[Layout('layouts.app')] #[Title('Verificar firma electrónica')] class extends Component
{
    // Código escrito por el usuario; se refleja en ?code= para poder compartir el enlace.
    #[Url]
    public string $code = '';

    // Código ya consultado (normalizado); lo fija solo el servidor al pasar el límite de consultas, así no se
    // pueden probar códigos cambiando $code sin pasar por lookup().
    #[Locked]
    public string $checkedCode = '';

    /** Consultas permitidas por usuario y minuto (2026-12-10): evita probar códigos en masa. */
    private const MAX_LOOKUPS_PER_MINUTE = 10;

    /** Abrir la página con ?code= en la URL consulta ese código (cuenta para el límite). */
    public function mount(): void
    {
        if (trim($this->code) !== '') {
            $this->lookup();
        }
    }

    /**
     * Código en el formato del sistema: mayúsculas, sin espacios y con el guion en la mitad.
     * Quita todo lo que no sea letra o número y, si quedan 8 caracteres, pone el guion tras
     * el cuarto. Ej.: " f3k9 7qpm " → "F3K97QPM" → "F3K9-7QPM". Con otra longitud se deja
     * sin guion (y simplemente no encontrará ninguna firma).
     */
    private function normalizedCode(): string
    {
        $plain = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($this->code)) ?? '';

        return strlen($plain) === 8 ? substr($plain, 0, 4).'-'.substr($plain, 4) : $plain;
    }

    /**
     * Firma con el código consultado (con su documento firmado cargado) o null si no hay consulta o el
     * código no existe.
     */
    #[Computed]
    public function signature(): ?ElectronicSignature
    {
        return $this->checkedCode === '' ? null
            : ElectronicSignature::query()->with('signable')->where('verification_code', $this->checkedCode)->first();
    }

    /** Botón Verificar: exige código (máx. 20 caracteres), lo deja normalizado y lo consulta. */
    public function verify(): void
    {
        $this->validate(['code' => ['required', 'string', 'max:20']], [], ['code' => 'código de verificación']);
        $this->lookup();
    }

    /**
     * Consulta el código si el usuario no superó MAX_LOOKUPS_PER_MINUTE consultas en el último minuto; si lo
     * superó, muestra cuántos segundos faltan y no consulta. Ej.: la consulta 11 dentro del mismo minuto →
     * "Demasiadas consultas: intenta de nuevo en 42 segundos."
     */
    private function lookup(): void
    {
        $this->code = $this->normalizedCode();
        $key = 'signature-verify:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, self::MAX_LOOKUPS_PER_MINUTE)) {
            $this->checkedCode = '';
            $this->addError('code', 'Demasiadas consultas: intenta de nuevo en '.RateLimiter::availableIn($key).' segundos.');

            return;
        }

        RateLimiter::hit($key, 60);
        $this->checkedCode = $this->code;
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

                    @if ($checkedCode !== '' && ! $errors->has('code'))
                        @php $signature = $this->signature; @endphp
                        <div class="mt-4" id="signature-result">
                            @if (! $signature)
                                <div class="alert alert-danger mb-0">
                                    <i class="bi bi-x-octagon me-1" aria-hidden="true"></i>
                                    No existe una firma con el código <strong>{{ $checkedCode }}</strong>. Revisa que esté bien escrito.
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

<?php

use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Modal de activación del doble factor (2FA de Fortify), incrustado en Mi cuenta → Seguridad. Flujo:
 * 1) 'start-two-factor-setup' genera el secreto y muestra el QR y la clave manual; 2) "Continuar" pasa al
 * paso de verificación si Fortify exige confirmación; 3) el código de 6 dígitos confirma el 2FA y se emite
 * 'two-factor-enabled' para que Seguridad lo muestre activo. Sin confirmación, el paso 2 ya termina.
 */
new class extends Component {
    // Viene de Seguridad (opción 'confirm' de Fortify); solo el servidor la fija.
    #[Locked]
    public bool $requiresConfirmation;

    // Se inició la activación (el secreto ya existe). El QR y la clave manual NO se guardan en propiedades
    // públicas (2026-12-10): los arma setupData() en cada render, así el secreto no viaja en el estado.
    #[Locked]
    public bool $setupStarted = false;

    // Paso del modal: false = QR y clave; true = pedir el código de verificación.
    public bool $showVerificationStep = false;

    // True cuando el 2FA quedó confirmado: el modal muestra el aviso de activación con el botón Cerrar.
    #[Locked]
    public bool $setupComplete = false;

    // Código de 6 caracteres de la app autenticadora; se valida solo al confirmar (onUpdate: false).
    #[Validate('required|string|size:6', onUpdate: false)]
    public string $code = '';

    /**
     * Recibe desde Seguridad si Fortify exige confirmar el 2FA con un código.
     */
    public function mount(bool $requiresConfirmation): void
    {
        $this->requiresConfirmation = $requiresConfirmation;
    }

    /**
     * Inicia la activación al abrir el modal: Fortify genera un secreto nuevo y códigos de recuperación para el
     * usuario autenticado (cada inicio reemplaza los anteriores) y luego se cargan el QR y la clave manual.
     */
    #[On('start-two-factor-setup')]
    public function startTwoFactorSetup(): void
    {
        $enableTwoFactorAuthentication = app(EnableTwoFactorAuthentication::class);
        $enableTwoFactorAuthentication(auth()->user());

        $this->reset('code', 'showVerificationStep', 'setupComplete');
        $this->setupStarted = true;
        unset($this->setupData);
    }

    /**
     * QR (SVG) y clave manual del secreto TOTP, solo mientras la activación está en curso (iniciada y sin
     * terminar). Se lee el usuario de nuevo (fresh(), para ver el secreto recién guardado) y el secreto se
     * descifra con decrypt(). Si no hay secreto o falla el descifrado, registra el error 'setupData' y devuelve
     * valores vacíos.
     *
     * @return array{qr: string, key: string}
     */
    #[Computed]
    public function setupData(): array
    {
        if (! $this->setupStarted || $this->setupComplete) {
            return ['qr' => '', 'key' => ''];
        }

        $user = auth()->user()?->fresh();

        try {
            if (! $user || ! $user->two_factor_secret) {
                throw new Exception('Two-factor setup secret is not available.');
            }

            return ['qr' => $user->twoFactorQrCodeSvg(), 'key' => decrypt($user->two_factor_secret)];
        } catch (Exception) {
            $this->addError('setupData', 'No se pudieron cargar los datos de activación.');

            return ['qr' => '', 'key' => ''];
        }
    }

    /**
     * Botón "Continuar" tras escanear el QR: si se exige confirmación pasa al paso del código; si no, el 2FA ya
     * quedó activo, así que cierra el modal y avisa a Seguridad con 'two-factor-enabled'.
     */
    public function showVerificationIfNecessary(): void
    {
        if ($this->requiresConfirmation) {
            $this->showVerificationStep = true;

            $this->resetErrorBag();

            return;
        }

        $this->finish();
    }

    /**
     * Confirma el 2FA con el código de 6 caracteres. Fortify lo verifica contra el secreto (código inválido =
     * error de validación en 'code') y fija two_factor_confirmed_at. Luego muestra el aviso de activación.
     */
    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication): void
    {
        $this->validate();

        $confirmTwoFactorAuthentication(auth()->user(), $this->code);

        $this->finish();
    }

    /**
     * 2FA activo: el modal pasa al aviso "Verificación en dos pasos activada" (con el botón Cerrar), deja de
     * mostrar el QR y la clave, y avisa a Seguridad con 'two-factor-enabled'. Antes se cerraba de inmediato y
     * el aviso nunca se veía (corregido el 2026-12-10).
     */
    private function finish(): void
    {
        $this->reset('code', 'showVerificationStep');
        $this->setupComplete = true;
        $this->resetErrorBag();
        unset($this->setupData);

        $this->dispatch('two-factor-enabled');
    }

    /**
     * Botón "Atrás" del paso de verificación: vuelve al QR y limpia el código y los errores.
     */
    public function resetVerification(): void
    {
        $this->reset('code', 'showVerificationStep');

        $this->resetErrorBag();
    }

    /**
     * Limpia todo el estado del modal (código, QR, clave manual, paso y "completado") y los errores, para no
     * dejar el secreto en el estado del componente. No desactiva el 2FA: si quedó sin confirmar, Seguridad lo
     * desactiva en su próximo mount().
     */
    public function closeModal(): void
    {
        $this->reset(
            'code',
            'setupStarted',
            'showVerificationStep',
            'setupComplete',
        );

        $this->resetErrorBag();
    }

    /**
     * Título, descripción y texto del botón según el paso: completado → "habilitado" con "Cerrar";
     * verificación → pedir el código; por defecto → escanear el QR. Textos traducidos con __().
     */
    #[Computed]
    public function modalConfig(): array
    {
        if ($this->setupComplete) {
            return [
                'title' => __('Two-factor authentication enabled'),
                'description' => __('Two-factor authentication is now enabled.'),
                'buttonText' => __('Close'),
            ];
        }

        if ($this->showVerificationStep) {
            return [
                'title' => __('Verify authentication code'),
                'description' => __('Enter the 6-digit code from your authenticator app.'),
                'buttonText' => __('Continue'),
            ];
        }

        return [
            'title' => __('Enable two-factor authentication'),
            'description' => __('To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.'),
            'buttonText' => __('Continue'),
        ];
    }
}; ?>

<flux:modal
    name="two-factor-setup-modal"
    class="max-w-md md:min-w-md"
    @close="closeModal"
>
        <div class="space-y-6">
            <div class="flex flex-col items-center space-y-4">
                <div class="p-0.5 w-auto rounded-full border border-stone-100 dark:border-stone-600 bg-white dark:bg-stone-800 shadow-sm">
                    <div class="p-2.5 rounded-full border border-stone-200 dark:border-stone-600 overflow-hidden bg-stone-100 dark:bg-stone-200 relative">
                        <div class="flex items-stretch absolute inset-0 w-full h-full divide-x [&>div]:flex-1 divide-stone-200 dark:divide-stone-300 justify-around opacity-50">
                            @for ($i = 1; $i <= 5; $i++)
                                <div></div>
                            @endfor
                        </div>

                        <div class="flex flex-col items-stretch absolute w-full h-full divide-y [&>div]:flex-1 inset-0 divide-stone-200 dark:divide-stone-300 justify-around opacity-50">
                            @for ($i = 1; $i <= 5; $i++)
                                <div></div>
                            @endfor
                        </div>

                        <flux:icon.qr-code class="relative z-20 dark:text-accent-foreground"/>
                    </div>
                </div>

                <div class="space-y-2 text-center">
                    <flux:heading size="lg">{{ $this->modalConfig['title'] }}</flux:heading>
                    <flux:text>{{ $this->modalConfig['description'] }}</flux:text>
                </div>
            </div>

            @if ($setupComplete)
                <flux:modal.close>
                    <flux:button variant="primary" class="w-full">{{ $this->modalConfig['buttonText'] }}</flux:button>
                </flux:modal.close>
            @elseif ($showVerificationStep)
                <div class="space-y-6">
                    <div
                        class="flex flex-col items-center space-y-3 justify-center"
                        x-data
                        x-init="$nextTick(() => $el.querySelector('input')?.focus())"
                    >
                        <flux:otp
                            name="code"
                            wire:model="code"
                            length="6"
                            label="OTP Code"
                            label:sr-only
                            class="mx-auto"
                        />
                    </div>

                    <div class="flex items-center space-x-3">
                        <flux:button
                            variant="outline"
                            class="flex-1"
                            wire:click="resetVerification"
                        >
                            {{ __('Back') }}
                        </flux:button>

                        <flux:button
                            variant="primary"
                            class="flex-1"
                            wire:click="confirmTwoFactor"
                            x-bind:disabled="$wire.code.length < 6"
                        >
                            {{ __('Confirm') }}
                        </flux:button>
                    </div>
                </div>
            @else
                @error('setupData')
                    <flux:callout variant="danger" icon="x-circle" heading="{{ $message }}"/>
                @enderror

                <div class="flex justify-center">
                    <div class="relative w-64 overflow-hidden border rounded-lg border-stone-200 dark:border-stone-700 aspect-square">
                        @empty($this->setupData['qr'])
                            <div class="absolute inset-0 flex items-center justify-center bg-white dark:bg-stone-700 animate-pulse">
                                <flux:icon.loading/>
                            </div>
                        @else
                            <div x-data class="flex items-center justify-center h-full p-4">
                                <div
                                    class="bg-white p-3 rounded"
                                    :style="($flux.appearance === 'dark' || ($flux.appearance === 'system' && $flux.dark)) ? 'filter: invert(1) brightness(1.5)' : ''"
                                >
                                    {!! $this->setupData['qr'] !!}
                                </div>
                            </div>
                        @endempty
                    </div>
                </div>

                <div>
                    <flux:button
                        :disabled="$errors->has('setupData')"
                        variant="primary"
                        class="w-full"
                        wire:click="showVerificationIfNecessary"
                    >
                        {{ $this->modalConfig['buttonText'] }}
                    </flux:button>
                </div>

                <div class="space-y-4">
                    <div class="relative flex items-center justify-center w-full">
                        <div class="absolute inset-0 w-full h-px top-1/2 bg-stone-200 dark:bg-stone-600"></div>
                        <span class="relative px-2 text-sm bg-white dark:bg-stone-800 text-stone-600 dark:text-stone-400">
                            {{ __('or, enter the code manually') }}
                        </span>
                    </div>

                    <div
                        class="flex items-center space-x-2"
                        x-data="{
                            copied: false,
                            async copy() {
                                try {
                                    await navigator.clipboard.writeText(@js($this->setupData['key']));
                                    this.copied = true;
                                    setTimeout(() => this.copied = false, 1500);
                                } catch (e) {
                                    console.warn('Could not copy to clipboard');
                                }
                            }
                        }"
                    >
                        <div class="flex items-stretch w-full border rounded-xl dark:border-stone-700">
                            @empty($this->setupData['key'])
                                <div class="flex items-center justify-center w-full p-3 bg-stone-100 dark:bg-stone-700">
                                    <flux:icon.loading variant="mini"/>
                                </div>
                            @else
                                <input
                                    type="text"
                                    readonly
                                    value="{{ $this->setupData['key'] }}"
                                    class="w-full p-3 bg-transparent outline-none text-stone-900 dark:text-stone-100"
                                />

                                <button
                                    @click="copy()"
                                    class="px-3 transition-colors border-l cursor-pointer border-stone-200 dark:border-stone-600"
                                >
                                    <flux:icon.document-duplicate x-show="!copied" variant="outline"></flux:icon>
                                    <flux:icon.check
                                        x-show="copied"
                                        variant="solid"
                                        class="text-green-500"
                                    ></flux:icon>
                                </button>
                            @endempty
                        </div>
                    </div>
                </div>
            @endif
        </div>
</flux:modal>

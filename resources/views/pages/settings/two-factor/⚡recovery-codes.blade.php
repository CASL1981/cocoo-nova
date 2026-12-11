<?php

use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Panel de códigos de recuperación del doble factor (Mi cuenta → Seguridad, cuando el 2FA está activo):
 * los muestra y permite regenerarlos. Cada código sirve una sola vez para entrar si se pierde el dispositivo.
 */
new class extends Component {
    // El usuario pidió ver los códigos. Los códigos no se guardan en propiedades públicas (2026-12-10): se
    // descifran en cada render con recoveryCodes(), así nunca viajan en el estado del componente, y solo se
    // pintan en la página después de pulsar "Ver códigos de recuperación".
    #[Locked]
    public bool $revealed = false;

    /** Muestra los códigos (botón "Ver códigos de recuperación"). */
    public function reveal(): void
    {
        $this->revealed = true;
    }

    /** Oculta los códigos y deja de pintarlos en la página. */
    public function hide(): void
    {
        $this->revealed = false;
    }

    /**
     * Genera un juego nuevo de códigos con la acción de Fortify (invalida todos los anteriores) y los muestra.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        $generateNewRecoveryCodes(auth()->user());

        $this->revealed = true;
        unset($this->recoveryCodes);
    }

    /**
     * Códigos del usuario, solo si los pidió ver y el 2FA está activo: two_factor_recovery_codes se guarda
     * cifrado como JSON (lista de cadenas), por eso se descifra y decodifica. Si falla, deja el error
     * 'recoveryCodes' y devuelve [].
     *
     * @return list<string>
     */
    #[Computed]
    public function recoveryCodes(): array
    {
        $user = auth()->user();

        if (! $this->revealed || ! $user->hasEnabledTwoFactorAuthentication() || ! $user->two_factor_recovery_codes) {
            return [];
        }

        try {
            return array_values((array) json_decode(decrypt($user->two_factor_recovery_codes), true));
        } catch (Exception) {
            $this->addError('recoveryCodes', 'No se pudieron cargar los códigos de recuperación.');

            return [];
        }
    }
}; ?>

<div
    class="py-6 space-y-6 border shadow-sm rounded-xl border-zinc-200 dark:border-white/10"
    wire:cloak
    x-data="{ showRecoveryCodes: false }"
>
    <div class="px-6 space-y-2">
        <div class="flex items-center gap-2">
            <flux:icon.lock-closed variant="outline" class="size-4"/>
            <flux:heading size="lg" level="3">{{ __('2FA recovery codes') }}</flux:heading>
        </div>
        <flux:text variant="subtle">
            {{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}
        </flux:text>
    </div>

    <div class="px-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:button
                x-show="!showRecoveryCodes"
                icon="eye"
                icon:variant="outline"
                variant="primary"
                @click="showRecoveryCodes = true;"
                wire:click="reveal"
                aria-expanded="false"
                aria-controls="recovery-codes-section"
            >
                {{ __('View recovery codes') }}
            </flux:button>

            <flux:button
                x-show="showRecoveryCodes"
                icon="eye-slash"
                icon:variant="outline"
                variant="primary"
                @click="showRecoveryCodes = false"
                wire:click="hide"
                aria-expanded="true"
                aria-controls="recovery-codes-section"
            >
                {{ __('Hide recovery codes') }}
            </flux:button>

            @if (filled($this->recoveryCodes))
                <flux:button
                    x-show="showRecoveryCodes"
                    icon="arrow-path"
                    variant="filled"
                    wire:click="regenerateRecoveryCodes"
                >
                    {{ __('Regenerate codes') }}
                </flux:button>
            @endif
        </div>

        <div
            x-show="showRecoveryCodes"
            x-transition
            id="recovery-codes-section"
            class="relative overflow-hidden"
            x-bind:aria-hidden="!showRecoveryCodes"
        >
            <div class="mt-3 space-y-3">
                @error('recoveryCodes')
                    <flux:callout variant="danger" icon="x-circle" heading="{{$message}}"/>
                @enderror

                @if (filled($this->recoveryCodes))
                    <div
                        class="grid gap-1 p-4 font-mono text-sm rounded-lg bg-zinc-100 dark:bg-white/5"
                        role="list"
                        aria-label="{{ __('Recovery codes') }}"
                    >
                        @foreach($this->recoveryCodes as $code)
                            <div
                                role="listitem"
                                class="select-text"
                                wire:loading.class="opacity-50 animate-pulse"
                            >
                                {{ $code }}
                            </div>
                        @endforeach
                    </div>
                    <flux:text variant="subtle" class="text-xs">
                        {{ __('Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.') }}
                    </flux:text>
                @endif
            </div>
        </div>
    </div>
</div>

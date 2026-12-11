<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Página a la que EnsurePasswordIsNotTemporary redirige a cualquier usuario
 * con clave temporal. Al guardar, limpia must_change_password y lo libera
 * hacia el resto de la aplicación.
 *
 * La ruta password.force-change queda fuera del middleware force.password.change para
 * evitar un bucle de redirecciones. Solo exige sesión iniciada (no hay permiso de rol).
 */
new #[Layout('layouts.auth')] #[Title('Actualiza tu contraseña')] class extends Component
{
    // Contraseña nueva y su confirmación; nunca se guardan en texto plano.
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Política única de contraseñas (PasswordPolicy vía Password::defaults()): mínimo 8
     * caracteres con mayúscula, minúscula, número y carácter especial; en producción
     * además se rechazan las filtradas (uncompromised). `confirmed` exige que coincida
     * con password_confirmation.
     *
     * Además debe ser distinta de la clave temporal (2026-12-10). Hoy la temporal nunca cumple la política
     * (SaveUser la genera sin caracteres especiales), pero esta regla lo garantiza aunque el generador cambie.
     */
    protected function rules(): array
    {
        return [
            'password' => ['required', 'confirmed', Password::defaults(), function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && Hash::check($value, (string) auth()->user()?->getAuthPassword())) {
                    $fail('La nueva contraseña debe ser distinta de la contraseña temporal.');
                }
            }],
        ];
    }

    /** Guarda la nueva contraseña (hash bcrypt), apaga la marca de clave temporal y lleva al inicio. */
    public function save(): void
    {
        $data = $this->validate();
        $user = auth()->user();

        // forceFill(): 'must_change_password' no es mass-assignable a propósito;
        // este es el único lugar legítimo del sistema donde debe apagarse.
        $user->forceFill([
            'password' => bcrypt($data['password']),
            'must_change_password' => false,
        ])->save();

        session()->flash('success', 'Tu contraseña fue actualizada correctamente.');
        // Recarga completa, sin wire:navigate: este layout (auth) y el de la aplicación cargan
        // Livewire/Alpine de forma distinta y la navegación SPA dejaría dos instancias activas.
        $this->redirectRoute('dashboard');
    }
};
?>

<div class="d-flex align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="card" style="max-width: 420px; width: 100%;">
        <div class="card-body p-4">
            <h4 class="mb-3">Actualiza tu contraseña</h4>
            <p class="text-muted small">Por seguridad, debes definir una contraseña propia antes de continuar.</p>

            <form wire:submit="save">
                <div class="mb-3">
                    <x-forms.input name="password" label="Nueva contraseña" type="password" autocomplete="new-password" />
                    <x-forms.password-requirements for="password" />
                </div>
                <div class="mb-3">
                    <x-forms.input name="password_confirmation" label="Confirmar contraseña" type="password" autocomplete="new-password" />
                </div>
                <button type="submit" class="btn btn-primary w-100">
                    Guardar y continuar
                    <span wire:loading class="spinner-border spinner-border-sm ms-1"></span>
                </button>
            </form>
        </div>
    </div>
</div>

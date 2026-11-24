<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Firma electrónica con reautenticación: antes de firmar, el usuario escribe su contraseña en un
 * modal de la misma pantalla (<x-signature-modal>), sin redirigir.
 *
 * La contraseña se pide en cada firma (no se recuerda como la confirmación de Fortify), se valida
 * en el servidor con límite de 5 intentos por minuto y se borra de la propiedad en la misma petición.
 * Las acciones que firman llaman a ensureSignatureConfirmed(): invocarlas directamente, sin pasar por
 * confirmSignature(), responde 403. La evidencia la registra la Action (RecordElectronicSignature).
 */
trait SignsElectronically
{
    public bool $showSignature = false;

    #[Locked]
    public string $signatureAction = '';

    public string $signaturePassword = '';

    // Solo vale true dentro de la petición que validó la contraseña: no viaja al navegador.
    protected bool $signatureConfirmed = false;

    /** Intentos de contraseña permitidos por minuto y usuario. */
    private const SIGNATURE_MAX_ATTEMPTS = 5;

    /**
     * Acciones que se firman, con el paso y un aviso opcional para el modal.
     *
     * @return array<string, array{label: string, warning?: string}>
     */
    abstract protected function signatureActions(): array;

    public function openSignature(string $action): void
    {
        abort_unless(array_key_exists($action, $this->signatureActions()), 404);

        $this->resetErrorBag('signaturePassword');
        $this->signaturePassword = '';
        $this->signatureAction = $action;
        $this->showSignature = true;
    }

    public function confirmSignature(): void
    {
        $action = $this->signatureAction;
        abort_unless(array_key_exists($action, $this->signatureActions()), 404);

        /** @var User $user */
        $user = Auth::user();
        $key = 'electronic-signature:'.$user->id;
        $password = $this->signaturePassword;
        $this->signaturePassword = '';

        if (RateLimiter::tooManyAttempts($key, self::SIGNATURE_MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'signaturePassword' => 'Demasiados intentos. Intenta de nuevo en '.RateLimiter::availableIn($key).' segundos.',
            ]);
        }

        if ($password === '' || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['signaturePassword' => 'La contraseña no es correcta.']);
        }

        RateLimiter::clear($key);
        $this->showSignature = false;
        $this->signatureConfirmed = true;

        $callback = [$this, $action];
        abort_unless(is_callable($callback), 404);

        try {
            app()->call($callback);
        } finally {
            $this->signatureConfirmed = false;
        }
    }

    /** Paso que se está firmando, para el modal. */
    public function signatureLabel(): string
    {
        return $this->signatureActions()[$this->signatureAction]['label'] ?? '';
    }

    public function signatureWarning(): ?string
    {
        return $this->signatureActions()[$this->signatureAction]['warning'] ?? null;
    }

    /** Las acciones que firman exigen haber pasado por confirmSignature() en esta petición. */
    protected function ensureSignatureConfirmed(): void
    {
        abort_unless($this->signatureConfirmed, 403, 'Esta acción se firma con tu contraseña.');
    }
}

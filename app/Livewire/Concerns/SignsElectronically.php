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
 *
 * Qué declara el componente:
 * - signatureActions(): lista blanca nombre de método => ['label' => paso, 'warning' => aviso?].
 *   La clave DEBE ser el nombre exacto de un método público del componente.
 * - Cada uno de esos métodos llama primero $this->ensureSignatureConfirmed() y luego la Action.
 * - La vista incluye <x-signature-modal> y los botones llaman openSignature('metodo').
 *
 * Orden de una firma:
 * 1. openSignature('approve'): valida que esté en la lista, limpia la contraseña y abre el modal.
 * 2. El usuario escribe la contraseña → confirmSignature(): límite de intentos, Hash::check,
 *    cierra el modal, marca $signatureConfirmed = true y llama al método 'approve'.
 * 3. 'approve' pasa ensureSignatureConfirmed() y ejecuta la Action, que registra la evidencia.
 * 4. Al terminar (con o sin error) $signatureConfirmed vuelve a false.
 * En pruebas se usa el macro ->sign('accion') de tests/Pest.php.
 */
trait SignsElectronically
{
    /** Visibilidad del modal de firma. */
    public bool $showSignature = false;

    /** Método que se va a firmar; bloqueado para que el navegador no lo cambie entre abrir y confirmar. */
    #[Locked]
    public string $signatureAction = '';

    /** Contraseña escrita en el modal; se vacía en la misma petición en que se valida. */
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

    /** Abre el modal para firmar $action; 404 si la acción no está en signatureActions(). */
    public function openSignature(string $action): void
    {
        abort_unless(array_key_exists($action, $this->signatureActions()), 404);

        $this->resetErrorBag('signaturePassword');
        $this->signaturePassword = '';
        $this->signatureAction = $action;
        $this->showSignature = true;
    }

    /**
     * Valida la contraseña y ejecuta la acción firmada.
     *
     * Límite: 5 intentos fallidos por usuario en una ventana de 60 segundos (clave
     * 'electronic-signature:{id}'). Ej. 5 contraseñas erradas seguidas: el 6.º intento se
     * rechaza sin revisar la contraseña con "Intenta de nuevo en N segundos"; la ventana
     * cuenta desde el primer fallo. Una contraseña correcta reinicia el contador.
     * Los errores se muestran en el campo signaturePassword (ValidationException) y el modal
     * sigue abierto. Si la acción falla, la firma no queda confirmada para otra llamada.
     */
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

    /** Aviso opcional del paso (ej. consecuencias de aprobar), o null si no tiene. */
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

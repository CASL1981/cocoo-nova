<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Configura Laravel Fortify (backend de autenticación): acciones, vistas Livewire de
 * autenticación, límites de intentos y la regla de inicio de sesión.
 */
class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Sin registros propios.
     */
    public function register(): void
    {
        //
    }

    /**
     * Registra acciones, vistas, límites y la autenticación personalizada.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();

        // Inicio de sesión: credenciales válidas y usuario Activo. Un usuario Pendiente o Inactivo recibe un mensaje
        // propio en lugar del genérico de credenciales inválidas.
        Fortify::authenticateUsing(function ($request) {
            $user = User::where('email', $request->email)->first();

            if (! $user || ! Hash::check($request->password, $user->password)) {
                return null;   // Fortify traduce esto al mensaje genérico "credenciales inválidas"
            }

            if ($user->status !== UserStatus::Active) {
                throw ValidationException::withMessages([
                    'email' => match ($user->status) {
                        UserStatus::Pending => 'Tu cuenta está pendiente de activación. Contacta al administrador.',
                        UserStatus::Inactive => 'Tu cuenta está inactiva. Contacta al administrador.',
                    },
                ]);
            }

            return $user;
        });
    }

    /**
     * Acciones de Fortify: restablecer contraseña y registro público.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Vistas de autenticación (páginas SFC en resources/views/pages/auth).
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('pages::auth.login'));
        Fortify::verifyEmailView(fn () => view('pages::auth.verify-email'));
        Fortify::twoFactorChallengeView(fn () => view('pages::auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('pages::auth.confirm-password'));
        Fortify::registerView(fn () => view('pages::auth.register'));
        Fortify::resetPasswordView(fn () => view('pages::auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('pages::auth.forgot-password'));
    }

    /**
     * Límites de intentos por minuto (protección contra fuerza bruta):
     * - two-factor: 5 por minuto por usuario en proceso de inicio de sesión (login.id).
     * - login: 5 por minuto por correo + IP. Ej.: "Ana@x.co|10.0.0.5" y "ana@x.co|10.0.0.5"
     *   comparten contador (se pasa a minúsculas y se translitera).
     * - passkeys: 10 por minuto por credencial (o sesión, si no viene) + IP.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}

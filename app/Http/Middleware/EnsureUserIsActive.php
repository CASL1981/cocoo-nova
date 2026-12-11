<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware "ensure.active": expulsa a un usuario que fue desactivado mientras tenía sesión.
 */
class EnsureUserIsActive
{
    /**
     * Si el usuario autenticado no está Activo (UserStatus::Active): cierra la sesión, la
     * invalida, regenera el token CSRF y lo envía al login con el aviso en el campo email.
     * Así la desactivación surte efecto en la siguiente petición, sin esperar a que expire.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== UserStatus::Active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Tu cuenta ha sido desactivada. Contacta al administrador.']);
        }

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * Política única de contraseñas de la aplicación: la usa la validación del servidor (Password::defaults) y la
 * lista de requisitos que se marca mientras el usuario escribe (componente forms.password-requirements).
 *
 * Reglas: mínimo 8 caracteres, una mayúscula, una minúscula, un número y un carácter especial. En producción
 * además se rechazan contraseñas que aparecen en filtraciones conocidas (servicio Have I Been Pwned).
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;

    /** Regla del servidor. */
    public static function rule(): Password
    {
        $rule = Password::min(self::MIN_LENGTH)->letters()->mixedCase()->numbers()->symbols();

        return app()->isProduction() ? $rule->uncompromised() : $rule;
    }

    /**
     * Requisitos visibles en pantalla. La clave la usa el componente para elegir la verificación en el navegador;
     * deben coincidir con rule() (la validación real siempre es la del servidor).
     *
     * @return array<string, string>
     */
    public static function requirements(): array
    {
        return [
            'length' => 'Mínimo '.self::MIN_LENGTH.' caracteres',
            'uppercase' => 'Una letra mayúscula',
            'lowercase' => 'Una letra minúscula',
            'number' => 'Un número',
            'symbol' => 'Un carácter especial (ej. ! @ # $ % * .)',
        ];
    }
}

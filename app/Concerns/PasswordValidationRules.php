<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * Reglas de contraseña compartidas por las acciones de Fortify y las pantallas de cuenta.
 */
trait PasswordValidationRules
{
    /**
     * Reglas de una contraseña nueva.
     *
     * Password::default() es la regla única definida por PasswordPolicy (mínimo 8 caracteres,
     * mayúscula, minúscula, número y carácter especial; uncompromised() solo en producción).
     * "confirmed" exige el campo password_confirmation igual.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', Password::default(), 'confirmed'];
    }

    /**
     * Reglas de la contraseña actual: "current_password" la compara con el hash del
     * usuario autenticado (se pide antes de cambiarla).
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    protected function currentPasswordRules(): array
    {
        return ['required', 'string', 'current_password'];
    }
}

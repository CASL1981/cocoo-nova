<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Acción de Fortify para "olvidé mi contraseña" (contrato ResetsUserPasswords).
 */
class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Valida y fija la nueva contraseña del usuario que siguió el enlace del correo.
     *
     * Reglas de PasswordPolicy (mínimo 8, mayúscula, minúscula, número y carácter especial)
     * con confirmación. forceFill() porque password no se asigna en masa; el cast "hashed"
     * del modelo la cifra al guardar.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();
    }
}

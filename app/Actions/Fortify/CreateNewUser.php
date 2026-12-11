<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Acción de registro público de Fortify (contrato CreatesNewUsers).
 *
 * Los usuarios de la aplicación los crea el administrador con SaveUser (contraseña temporal);
 * esta clase solo se usa si la función de registro de Fortify está habilitada.
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Valida y crea un usuario registrado por sí mismo.
     *
     * Reglas: nombre y correo único (profileRules) y contraseña según PasswordPolicy con
     * confirmación. La contraseña se guarda en texto y el cast "hashed" del modelo la cifra.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
    }
}

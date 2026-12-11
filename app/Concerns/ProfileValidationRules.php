<?php

namespace App\Concerns;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Reglas de nombre y correo del perfil, compartidas por el registro de Fortify y Mi cuenta.
 */
trait ProfileValidationRules
{
    /**
     * Reglas del perfil (nombre y correo).
     *
     * @param  int|null  $userId  Usuario que se edita (su propio correo no cuenta como repetido); null al registrar.
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Nombre obligatorio de hasta 255 caracteres.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Correo obligatorio, con formato válido, de hasta 255 caracteres y único en users.
     * Rule::unique sobre el modelo no excluye eliminados: un correo de un usuario eliminado
     * lógicamente sigue ocupado.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}

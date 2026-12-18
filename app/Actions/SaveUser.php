<?php

namespace App\Actions;

use App\Models\User;
use App\Notifications\Users\TemporaryPasswordAssigned;
use App\Notifications\Users\UserCreatedConfirmation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\HumanResources\App\Actions\EmployeeUserAccount;
use Modules\HumanResources\App\Models\Employee;

/**
 * Crea o actualiza un usuario.
 *
 * - Al CREAR: genera una contraseña temporal, la envía por correo al nuevo
 *   usuario, notifica al administrador (sin la clave) y marca
 *   must_change_password para forzar su cambio en el primer inicio de sesión.
 * - Al EDITAR: nunca toca la contraseña; ese flujo quedó fuera de aquí por diseño
 *   (todo cambio de clave pasa por la contraseña temporal o por "olvidé mi clave").
 */
final class SaveUser
{
    /**
     * Guarda el usuario y, si se envía, su foto de perfil.
     *
     * La foto nueva se guarda en el disco public (carpeta profile-photos) y la anterior se
     * borra solo después de guardar el usuario, para no dejarlo sin foto si algo falla antes.
     *
     * @param  array<string, mixed>  $data  Datos ya validados del formulario (sin contraseña).
     * @param  User|null  $user  null = crear; un usuario existente = editar.
     * @param  UploadedFile|null  $photo  Foto nueva; null conserva la actual.
     * @param  Employee|null  $employee  Empleado del usuario (todo usuario es un empleado, 2026-12-16): al crear queda
     *                                   enlazado a él; sus datos ya vienen en $data (SyncEmployeeUser::valuesFor()).
     */
    public function execute(array $data, ?User $user = null, ?UploadedFile $photo = null, ?Employee $employee = null): User
    {
        $isCreating = $user === null;
        $user ??= new User;
        $previousPath = $user->profile_photo_path;

        if ($photo) {
            $data['profile_photo_path'] = $photo->store('profile-photos', 'public');
        }

        $temporaryPassword = null;

        if ($isCreating) {
            $temporaryPassword = $this->generateTemporaryPassword();
            $data['password'] = Hash::make($temporaryPassword);
        }

        $user->fill($data);

        if ($isCreating) {
            // Se fuerza aparte del fill() porque must_change_password no es
            // mass-assignable a propósito (ver la migración): ningún formulario
            // debe poder alterarla, solo este punto exacto del código.
            $user->must_change_password = true;
        }

        $user->save();

        if ($employee !== null && $employee->user_id === null) {
            (new EmployeeUserAccount)->link($employee, $user);
        }

        if ($isCreating) {
            $user->notify(new TemporaryPasswordAssigned($temporaryPassword));

            // Solo notifica al admin si la creación ocurrió dentro de una sesión
            // autenticada (por ejemplo, no aplicaría en un seeder de consola).
            if ($creator = Auth::user()) {
                $creator->notify(new UserCreatedConfirmation($user));
            }
        }

        if ($photo && $previousPath) {
            Storage::disk('public')->delete($previousPath);
        }

        return $user;
    }

    /**
     * Genera una contraseña temporal sin símbolos, para que sea fácil de
     * transcribir a mano si el correo se abre en un dispositivo distinto
     * al que se usará para iniciar sesión.
     *
     * 12 caracteres de letras y números: 62^12 ≈ 3,2 × 10^21 combinaciones, suficiente
     * para una clave de un solo uso que el usuario debe cambiar al primer ingreso.
     * Str::password() garantiza al menos una letra y un número, pero no mayúscula y
     * minúscula a la vez (PasswordPolicy no se aplica aquí porque la clave no la escribe
     * el usuario; sí se exige al cambiarla).
     */
    private function generateTemporaryPassword(): string
    {
        return Str::password(length: 12, letters: true, numbers: true, symbols: false, spaces: false);
    }
}

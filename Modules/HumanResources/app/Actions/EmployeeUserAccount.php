<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\Users\TemporaryPasswordAssigned;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Exceptions\UserTransferRequired;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\UserAssignment;

/**
 * Enlace y traspaso del usuario del sistema entre empleados (decisión del 2026-12-16).
 *
 * Un cargo con correo institucional (ej. Coordinador de Talento Humano) conserva su usuario cuando la persona cambia:
 * al retirarse el empleado su usuario queda inactivo; al asignar ese correo institucional al reemplazo (con
 * confirmación) el MISMO usuario pasa al reemplazo con su rol y configuración. Cada titularidad queda en
 * hr_user_assignments, porque el historial del usuario (auditoría, requisiciones, aprobaciones) es del usuario.
 *
 * El traspaso protege la cuenta: contraseña temporal nueva enviada al correo institucional, cambio obligatorio,
 * sesiones cerradas y sin verificación en dos pasos, passkeys ni foto del titular anterior. Las firmas electrónicas no
 * cambian: guardan el nombre y la cédula de quien firmó.
 */
final class EmployeeUserAccount
{
    /** Enlaza un usuario a un empleado y abre su titularidad. */
    public function link(Employee $employee, User $user, string $reason = UserAssignment::REASON_LINK): void
    {
        $employee->forceFill(['user_id' => $user->id])->save();

        UserAssignment::query()->create([
            'user_id' => $user->id, 'employee_id' => $employee->id, 'started_at' => now(), 'reason' => $reason,
        ]);
    }

    /**
     * Usuario que pasaría al empleado por su correo institucional: el usuario con ese correo de ingreso cuyo titular
     * es otro empleado ya retirado. null si el correo no es de ningún usuario, ya es el del empleado o es el usuario sin
     * empleado de la misma persona (misma identificación o el que se está enlazando): eso es un enlace, no un traspaso.
     *
     * @throws ValidationException si el usuario de ese correo es de un empleado activo o el empleado ya tiene otro usuario
     */
    public function transferCandidate(Employee $employee, ?string $institutionalEmail, ?int $linkingUserId = null): ?User
    {
        if ($institutionalEmail === null || $institutionalEmail === '') {
            return null;
        }

        $user = User::query()->with('employee')->whereRaw('LOWER(email) = ?', [mb_strtolower($institutionalEmail)])->first();

        if ($user === null || ($employee->exists && $user->id === $employee->user_id)) {
            return null;
        }

        $holder = $user->employee;

        if ($holder === null && ($user->id === $linkingUserId || $user->identification === $employee->identification)) {
            return null;
        }

        if ($holder !== null && $holder->isActive()) {
            throw ValidationException::withMessages(['institutional_email' => "Este correo es el usuario de {$holder->fullName()}, que sigue activo: retíralo primero."]);
        }

        if ($employee->user_id !== null) {
            throw ValidationException::withMessages(['institutional_email' => 'El empleado ya tiene su propio usuario del sistema: no puede recibir el de este correo.']);
        }

        return $user;
    }

    /**
     * Pide confirmar el traspaso (la pantalla lo pregunta y vuelve a guardar confirmando).
     *
     * @throws UserTransferRequired siempre
     */
    public function requireConfirmation(Employee $employee, User $user): never
    {
        $holder = $user->employee?->fullName() ?? 'un titular anterior';

        throw UserTransferRequired::withMessages(['institutional_email' => "El correo {$user->email} es el usuario de {$holder} (retirado). "
            ."¿Traspasar ese usuario, con su rol y configuración, a {$employee->fullName()}? Recibirá una contraseña temporal "
            .'y el historial del usuario quedará con el nuevo titular.']);
    }

    /** Traspasa el usuario al empleado: cierra la titularidad anterior, abre la nueva y protege la cuenta. */
    public function transfer(Employee $employee, User $user): void
    {
        Employee::withTrashed()->where('user_id', $user->id)->whereKeyNot($employee->id)->update(['user_id' => null]);
        UserAssignment::query()->where('user_id', $user->id)->whereNull('ended_at')->update(['ended_at' => now()]);

        $this->link($employee, $user, UserAssignment::REASON_TRANSFER);
        $this->resetAccess($user);
    }

    /** Nueva contraseña temporal, sesiones cerradas y sin datos de acceso del titular anterior. */
    private function resetAccess(User $user): void
    {
        $password = Str::password(length: 12, letters: true, numbers: true, symbols: false, spaces: false);
        $photo = $user->profile_photo_path;

        $user->forceFill([
            'password' => Hash::make($password), 'must_change_password' => true, 'status' => UserStatus::Active,
            'remember_token' => null, 'profile_photo_path' => null,
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
        ])->save();

        DB::table('passkeys')->where('user_id', $user->id)->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if ($photo !== null) {
            Storage::disk('public')->delete($photo);
        }

        // Se envía al terminar la transacción: si algo falla, no llega una contraseña que no quedó guardada.
        DB::afterCommit(fn () => $user->notify(new TemporaryPasswordAssigned($password)));
    }
}

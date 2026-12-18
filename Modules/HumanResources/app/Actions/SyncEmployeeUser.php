<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use App\Enums\UserStatus;
use App\Models\User;
use Modules\HumanResources\App\Models\Employee;

/**
 * Copia en el usuario del sistema los datos que pertenecen al empleado (decisión del 2026-12-16: todo usuario es un
 * empleado). El empleado manda en identificación, nombres, apellidos, correo de ingreso, sede y proceso (el del cargo);
 * el usuario solo administra rol, estado de acceso y solicitud de suministros.
 *
 * Las columnas siguen en users como copia (las leen requisiciones, pendientes, aprobaciones y reportes) y solo se
 * escriben desde aquí. Un empleado inactivo (retiro) inactiva su usuario; reactivar el empleado no reactiva el usuario.
 */
final class SyncEmployeeUser
{
    /** Columna de users => nombre que ve el usuario en el aviso "datos del usuario actualizados". */
    public const FIELD_LABELS = [
        'identification' => 'identificación', 'name' => 'nombres', 'lastname' => 'apellidos', 'email' => 'correo de ingreso',
        'process_id' => 'proceso', 'service_point_id' => 'sede', 'status' => 'estado (inactivado)',
    ];

    /**
     * Valores del usuario que salen del empleado. Ej.: cargo "Auxiliar Administrativo" → process_id del proceso
     * Administrativo.
     *
     * @return array<string, mixed>
     */
    public static function valuesFor(Employee $employee): array
    {
        $employee->loadMissing('position:id,process_id');

        return [
            'identification' => $employee->identification,
            'name' => $employee->first_name,
            'lastname' => $employee->last_name,
            // Correo de ingreso: el institucional si existe; si no, el personal.
            'email' => $employee->loginEmail(),
            'process_id' => $employee->position?->process_id,
            'service_point_id' => $employee->service_point_id,
        ];
    }

    /**
     * Actualiza el usuario enlazado y devuelve los campos que cambiaron (vacío si no tiene usuario o nada cambió).
     *
     * @return list<string> etiquetas de FIELD_LABELS, ej. ['proceso', 'sede']
     */
    public function execute(Employee $employee): array
    {
        $user = $employee->user_id === null ? null : User::withTrashed()->find($employee->user_id);

        if ($user === null) {
            return [];
        }

        $user->fill(self::valuesFor($employee));

        if (! $employee->isActive() && $user->status === UserStatus::Active) {
            $user->status = UserStatus::Inactive;
        }

        $changed = array_keys($user->getDirty());
        $user->save();

        return array_values(array_intersect_key(self::FIELD_LABELS, array_flip($changed)));
    }

    /**
     * Sincroniza los usuarios de todos los empleados con ese cargo (cuando el cargo cambia de proceso).
     *
     * @return int usuarios que cambiaron
     */
    public function forPosition(int $positionId): int
    {
        return Employee::withTrashed()->where('position_id', $positionId)->whereNotNull('user_id')->get()->filter(fn (Employee $employee): bool => $this->execute($employee) !== [])->count();
    }

    /**
     * Texto del aviso para el usuario de la pantalla; null si nada cambió.
     *
     * @param  list<string>  $changes
     */
    public static function message(array $changes): ?string
    {
        return $changes === [] ? null : 'Se actualizaron los datos del usuario del sistema: '.implode(', ', $changes).'.';
    }
}

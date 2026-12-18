<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Models\Employee;

/**
 * Autorización de Talento Humano → Empleados (línea de permisos `employees`).
 *
 * - Los empleados no se eliminan ni se restauran: se inactivan (RN-03).
 * - Duplicar no aplica (identificación y correo son únicos).
 * - No se inactiva un empleado con contrato activo (fase 4).
 * - Datos sensibles (PEP, recursos públicos, población especial; luego salario y salud) solo con `employees-process`
 *   (decisión del 2026-12-15, como viewSensitive de proveedores).
 */
final class EmployeePolicy
{
    use HasStandardModuleAbilities {
        toggle as private togglePermission;
    }

    protected string $module = 'employees';

    /**
     * Activar o inactivar: permiso toggle y, para inactivar (retiro), que no tenga un contrato activo: primero se
     * termina el contrato (regla 6 de la especificación, fase 4).
     */
    public function toggle(User $actor, Model $model): bool
    {
        return $this->togglePermission($actor, $model) && $model instanceof Employee
            && ! ($model->isActive() && $model->hasActiveContract())
            // Reingreso: no se reactiva si su correo institucional ya lo usa otro empleado activo (ej. su reemplazo).
            && ($model->isActive() || $model->institutionalEmailHolder() === null);
    }

    public function delete(User $actor, Model $model): bool
    {
        return false;
    }

    public function restore(User $actor, Model $model): bool
    {
        return false;
    }

    public function duplicate(User $actor, Model $model): bool
    {
        return false;
    }

    /** Ver los datos sensibles del empleado: permiso `employees-process`. */
    public function viewSensitive(User $actor): bool
    {
        return $this->can($actor, 'process');
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksModulePermissions;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Models\Employee;

/**
 * Autorización común de las líneas de la hoja de vida (grupo familiar, experiencia, información académica), con la
 * línea de permisos `employees`: read consulta, create agrega, update edita, delete elimina y reverse restaura.
 * Todo cambio exige además que el empleado esté activo (RN-04: la hoja de vida de un inactivo solo se consulta).
 * No se duplican ni se activan o inactivan.
 */
abstract class EmployeeResumeLinePolicy
{
    use ChecksModulePermissions;

    protected string $module = 'employees';

    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    public function view(User $actor, Model $line): bool
    {
        return $this->can($actor, 'read');
    }

    /** Agregar una línea a la hoja de vida de $employee. */
    public function create(User $actor, ?Employee $employee = null): bool
    {
        return $this->can($actor, 'create') && (bool) $employee?->isActive();
    }

    public function update(User $actor, Model $line): bool
    {
        return $this->can($actor, 'update') && ! $this->trashed($line) && $this->employeeActive($line);
    }

    public function delete(User $actor, Model $line): bool
    {
        return $this->can($actor, 'delete') && $this->employeeActive($line);
    }

    public function restore(User $actor, Model $line): bool
    {
        return $this->can($actor, 'reverse') && $this->employeeActive($line);
    }

    public function duplicate(User $actor, Model $line): bool
    {
        return false;
    }

    public function toggle(User $actor, Model $line): bool
    {
        return false;
    }

    protected function employeeActive(Model $line): bool
    {
        return (bool) Employee::query()->whereKey($line->getAttribute('employee_id'))->first()?->isActive();
    }

    private function trashed(Model $line): bool
    {
        return method_exists($line, 'trashed') && $line->trashed();
    }
}

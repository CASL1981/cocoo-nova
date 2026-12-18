<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Models\Contract;

/**
 * Autorización de Talento Humano → Contratos (línea de permisos `employee-contracts`; fase 4).
 *
 * - read consulta, create crea (con employees-process: el salario es obligatorio), update edita un contrato activo
 *   (sin employees-process conserva el salario), process termina y reverse reabre.
 * - Los contratos no se eliminan, no se restauran ni se duplican (RN-03).
 * - Salario y PDF son datos sensibles: además exigen `employees-process` (D3).
 */
final class ContractPolicy
{
    use HasStandardModuleAbilities {
        create as private createPermission;
        update as private updatePermission;
    }

    protected string $module = 'employee-contracts';

    /** Crear: permiso create y ver el salario, porque es obligatorio en un contrato nuevo. */
    public function create(User $actor): bool
    {
        return $this->createPermission($actor) && $this->viewSalary($actor);
    }

    /** Editar: permiso update y contrato activo (el terminado queda en consulta). */
    public function update(User $actor, Model $model): bool
    {
        return $this->updatePermission($actor, $model) && $model instanceof Contract && $model->isActive();
    }

    public function delete(User $actor, Model $model): bool
    {
        return false;
    }

    public function restore(User $actor, Model $model): bool
    {
        return false;
    }

    public function toggle(User $actor, Model $model): bool
    {
        return false;
    }

    public function duplicate(User $actor, Model $model): bool
    {
        return false;
    }

    /** Terminar: permiso process y contrato activo. */
    public function terminate(User $actor, Contract $contract): bool
    {
        return $this->can($actor, 'process') && $contract->isActive();
    }

    /**
     * Reabrir: permiso reverse, contrato terminado y empleado activo sin otro contrato activo (RN-05). Requiere el
     * empleado del contrato (se consulta si no viene cargado).
     */
    public function reopen(User $actor, Contract $contract): bool
    {
        if (! $this->can($actor, 'reverse') || $contract->isActive()) {
            return false;
        }

        $employee = $contract->employee()->first();

        return $employee !== null && $employee->isActive() && ! $employee->hasActiveContract();
    }

    /** Ver el salario: dato sensible del empleado (employees-process, como EmployeePolicy::viewSensitive). */
    public function viewSalary(User $actor): bool
    {
        return $actor->can('employees-process');
    }

    /** Descargar el PDF del contrato (muestra el salario): read del módulo y employees-process. */
    public function downloadPdf(User $actor, Contract $contract): bool
    {
        return $this->can($actor, 'read') && $this->viewSalary($actor);
    }
}

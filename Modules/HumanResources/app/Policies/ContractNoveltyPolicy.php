<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksModulePermissions;
use Illuminate\Database\Eloquent\Model;
use Modules\HumanResources\App\Models\Contract;
use Modules\HumanResources\App\Models\ContractNovelty;

/**
 * Seguridad social y novedades de un contrato (fase 5), con la línea de permisos del contrato `employee-contracts`:
 * read consulta, create agrega, update edita, delete elimina y reverse restaura. Todo cambio exige el contrato activo
 * (RN-10: las de un contrato terminado quedan en consulta). El salario es sensible: agregar exige además
 * employees-process (es obligatorio); editar sin ese permiso conserva el guardado. No se duplican ni se inactivan.
 */
final class ContractNoveltyPolicy
{
    use ChecksModulePermissions;

    protected string $module = 'employee-contracts';

    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    public function view(User $actor, Model $novelty): bool
    {
        return $this->can($actor, 'read');
    }

    /** Agregar una novedad al contrato $contract (activo) con permiso de ver el salario. */
    public function create(User $actor, ?Contract $contract = null): bool
    {
        return $this->can($actor, 'create') && $actor->can('employees-process') && (bool) $contract?->isActive();
    }

    public function update(User $actor, Model $novelty): bool
    {
        return $this->can($actor, 'update') && $novelty instanceof ContractNovelty && ! $novelty->trashed() && $this->contractActive($novelty);
    }

    public function delete(User $actor, Model $novelty): bool
    {
        return $this->can($actor, 'delete') && $novelty instanceof ContractNovelty && $this->contractActive($novelty);
    }

    /** Restaurar: reverse, contrato activo y sin cruzarse con las novedades vigentes del contrato. */
    public function restore(User $actor, Model $novelty): bool
    {
        return $this->can($actor, 'reverse') && $novelty instanceof ContractNovelty && $this->contractActive($novelty)
            && ContractNovelty::overlapping($novelty->contract_id, $novelty->starts_on, $novelty->ends_on, $novelty->id) === null;
    }

    public function duplicate(User $actor, Model $novelty): bool
    {
        return false;
    }

    public function toggle(User $actor, Model $novelty): bool
    {
        return false;
    }

    private function contractActive(ContractNovelty $novelty): bool
    {
        return (bool) Contract::query()->whereKey($novelty->contract_id)->first()?->isActive();
    }
}

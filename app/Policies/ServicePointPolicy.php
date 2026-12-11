<?php

namespace App\Policies;

use App\Models\ServicePoint;
use App\Models\User;
use App\Policies\Concerns\ChecksModulePermissions;

/**
 * Autoriza el CRUD de ServicePoint usando los permisos reales del catálogo
 * (service-points-read, service-points-create, etc.), igual que User y Role.
 * Regla extra: no se elimina una sede en uso (ServicePoint::usageReason()). No define toggle, restore ni import:
 * el Gate los niega.
 */
class ServicePointPolicy
{
    use ChecksModulePermissions;

    protected string $module = 'service-points';

    public function viewAny(User $actor): bool
    {
        return $this->can($actor, 'read');
    }

    public function view(User $actor, ServicePoint $servicePoint): bool
    {
        return $this->can($actor, 'read');
    }

    public function create(User $actor): bool
    {
        return $this->can($actor, 'create');
    }

    /** Duplicar un registro exige el mismo permiso de crear. */
    public function duplicate(User $actor, ServicePoint $servicePoint): bool
    {
        return $this->can($actor, 'create');
    }

    public function update(User $actor, ServicePoint $servicePoint): bool
    {
        return $this->can($actor, 'update');
    }

    public function delete(User $actor, ServicePoint $servicePoint): bool
    {
        // Una sede en uso no se elimina (2026-12-10): usuarios, pendientes, productos nuevos, requisiciones u
        // órdenes de compra (incluidos eliminados), ni la Oficina Principal. Ver ServicePoint::usageReason().
        return $this->can($actor, 'delete') && $servicePoint->usageReason() === null;
    }
}

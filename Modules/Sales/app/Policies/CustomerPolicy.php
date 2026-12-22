<?php

declare(strict_types=1);

namespace Modules\Sales\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Sales\App\Models\Customer;

/**
 * Autorización de Ventas → Clientes (línea customers).
 *
 * - update: permiso update y un formato en Borrador (solo el Borrador se edita; la actualización anual llega en la fase 2).
 * - delete: solo un cliente Pendiente o Rechazado que nunca tuvo un formato aprobado (un error de registro); restore = reverse.
 * - toggle: solo Activo ↔ Inactivo (Pendiente y Rechazado dependen de su formato).
 * - viewSensitive: customers-process (información financiera y PEP del formulario).
 * - Duplicar no aplica: cada cliente es un tercero único.
 */
final class CustomerPolicy
{
    use HasStandardModuleAbilities {
        update as private updatePermission;
        delete as private deletePermission;
        toggle as private togglePermission;
    }

    protected string $module = 'customers';

    public function update(User $actor, Model $model): bool
    {
        return $this->updatePermission($actor, $model) && $model instanceof Customer
            && ! $model->trashed() && $model->openVersion?->isDraft() === true;
    }

    public function delete(User $actor, Model $model): bool
    {
        return $this->deletePermission($actor, $model) && $model instanceof Customer && $model->canBeDeleted();
    }

    public function toggle(User $actor, Model $model): bool
    {
        return $this->togglePermission($actor, $model) && $model instanceof Customer && $model->canToggleStatus();
    }

    public function duplicate(User $actor, Model $model): bool
    {
        return false;
    }

    /** Ver la información financiera y PEP del formulario (customers-process). */
    public function viewSensitive(User $actor): bool
    {
        return $this->can($actor, 'process');
    }
}

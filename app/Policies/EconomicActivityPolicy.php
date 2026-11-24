<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EconomicActivity;
use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;

/**
 * Autorización de Configuración → Actividades económicas (CIIU).
 *
 * Además del permiso: una actividad en uso por algún FO-300-01 no se elimina (solo se inactiva).
 */
final class EconomicActivityPolicy
{
    use HasStandardModuleAbilities {
        delete as private deletePermission;
    }

    protected string $module = 'economic-activities';

    /** @param EconomicActivity $model */
    public function delete(User $actor, Model $model): bool
    {
        return $this->deletePermission($actor, $model) && ! $model->isInUse();
    }
}

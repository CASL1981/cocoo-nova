<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Process;
use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;

/**
 * Autorización del catálogo de procesos (Utilidades → Procesos, permisos processes-*).
 * Regla extra: no se elimina un proceso en uso (Process::usageReason()).
 */
final class ProcessPolicy
{
    use HasStandardModuleAbilities {
        delete as protected standardDelete;
    }

    protected string $module = 'processes';

    /**
     * Un proceso en uso no se elimina (2026-12-10): usuarios, reemplazos, cargos, requisiciones o prórrogas
     * (incluidos eliminados), ni los que el sistema busca por nombre. Se inactiva en su lugar.
     */
    public function delete(User $actor, Model $model): bool
    {
        return $this->standardDelete($actor, $model) && $model instanceof Process && $model->usageReason() === null;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\App\Models\KardexMovement;

/**
 * Autorización de Administrativo → Kardex (línea de permisos kardex).
 *
 * read = consultar · create = entradas, salidas y ajustes · reverse = anular · import = saldos
 * iniciales. Los movimientos nunca se editan ni se eliminan.
 */
final class KardexMovementPolicy
{
    use HasStandardModuleAbilities;

    protected string $module = 'kardex';

    /** Anular: permiso reverse, y que no sea una anulación ni esté ya anulado. */
    public function void(User $actor, KardexMovement $movement): bool
    {
        return $this->can($actor, 'reverse')
            && $movement->type !== KardexMovementType::Void
            && ! $movement->voidingMovement()->exists();
    }
}

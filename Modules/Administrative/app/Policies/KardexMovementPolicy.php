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

    /** Slug de la línea de permisos: las habilidades estándar exigen `kardex-{acción}`. */
    protected string $module = 'kardex';

    /**
     * Anular un movimiento (crea el movimiento contrario fechado hoy): exige el permiso `kardex-reverse`,
     * que el movimiento no sea él mismo una anulación (no se anula una anulación) y que no tenga ya
     * un movimiento que lo anule (cada movimiento se anula una sola vez).
     */
    public function void(User $actor, KardexMovement $movement): bool
    {
        return $this->can($actor, 'reverse')
            && $movement->type !== KardexMovementType::Void
            && ! $movement->voidingMovement()->exists();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Policies;

use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;

/**
 * Autorización de la gestión de Oficina Principal (línea de permisos inventory-balances):
 * ver el inventario y la asignación (read), cargar el archivo del ERP (import),
 * asignar cantidades enviadas (process) y corregirlas (reverse).
 *
 * A diferencia de NewProductPolicy, aquí no se exige ser usuario de Oficina Principal:
 * basta el permiso del rol (estas pantallas solo se asignan a roles de Oficina Principal).
 * Las demás habilidades (viewAny, import...) vienen de HasStandardModuleAbilities.
 */
final class InventoryBalancePolicy
{
    use HasStandardModuleAbilities;

    protected string $module = 'inventory-balances';

    /** Asignar enviado, marcar Pendiente y asignar TB (permiso inventory-balances-process). */
    public function process(User $actor): bool
    {
        return $this->can($actor, 'process');
    }

    /**
     * Corregir la cantidad enviada de un ítem desde la consulta de ítems y cambiar o quitar
     * un TB ya asignado (permiso inventory-balances-reverse).
     */
    public function reverse(User $actor): bool
    {
        return $this->can($actor, 'reverse');
    }
}

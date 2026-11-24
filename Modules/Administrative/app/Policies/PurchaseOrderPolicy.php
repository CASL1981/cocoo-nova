<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Policies;

use App\Enums\UserStatus;
use App\Models\User;
use App\Policies\Concerns\HasStandardModuleAbilities;
use Illuminate\Database\Eloquent\Model;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\App\Models\PurchaseOrder;
use Modules\Administrative\App\Support\PurchaseOrderRules;

/**
 * Autorización de las órdenes de compra (línea purchase-orders, decisiones del 2026-11-20):
 * - read consulta, create crea (generar desde el consolidado u orden libre), update edita borradores.
 * - process revisa, envía al proveedor, registra recepciones, compras por caja menor y cierra con faltantes.
 * - reverse devuelve a borrador y anula.
 * - Aprobar NO es permiso de rol: aprueba el director del proceso Administrativo o su reemplazo vigente
 *   (Procesos y reemplazos), quien también puede ver la orden aunque no tenga permiso de lectura.
 * - Una orden nunca se elimina (con número o sin él): se anula con motivo.
 */
final class PurchaseOrderPolicy
{
    use HasStandardModuleAbilities {
        view as private viewPermission;
        update as private updatePermission;
    }

    protected string $module = 'purchase-orders';

    /** @param PurchaseOrder $model */
    public function view(User $actor, Model $model): bool
    {
        return $this->viewPermission($actor, $model) || $this->rules()->isApprover($actor);
    }

    /** Editar encabezado y líneas: solo en borrador. @param PurchaseOrder $model */
    public function update(User $actor, Model $model): bool
    {
        return $this->updatePermission($actor, $model) && $model instanceof PurchaseOrder && $model->isEditable();
    }

    public function delete(User $actor, Model $model): bool
    {
        return false;
    }

    public function restore(User $actor, Model $model): bool
    {
        return false;
    }

    public function review(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'process') && $order->status === PurchaseOrderStatus::Draft;
    }

    public function approve(User $actor, PurchaseOrder $order): bool
    {
        return $actor->status === UserStatus::Active && $order->status === PurchaseOrderStatus::Reviewed && $this->rules()->isApprover($actor);
    }

    /** Enviar, recibir y cerrar con faltantes: orden aprobada que espera mercancía. */
    public function handleGoods(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'process') && $order->status->awaitsGoods();
    }

    public function returnToDraft(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'reverse') && in_array($order->status, [PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved], true);
    }

    public function void(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'reverse')
            && in_array($order->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent], true);
    }

    /** Registrar una compra por caja menor (sin orden) para una requisición. */
    public function pettyCash(User $actor): bool
    {
        return $this->can($actor, 'process');
    }

    private function rules(): PurchaseOrderRules
    {
        return app(PurchaseOrderRules::class);
    }
}

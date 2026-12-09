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

    /** Slug de la línea de permisos: las habilidades estándar exigen `purchase-orders-{acción}`. */
    protected string $module = 'purchase-orders';

    /**
     * Ver una orden: quien tenga `purchase-orders-read` o quien sea aprobador (director del proceso
     * Administrativo o su reemplazo vigente), aunque no tenga permiso de lectura. Por eso la ruta
     * purchase-orders.show no usa el middleware module.permission.
     *
     * @param  PurchaseOrder  $model
     */
    public function view(User $actor, Model $model): bool
    {
        return $this->viewPermission($actor, $model) || $this->rules()->isApprover($actor);
    }

    /**
     * Editar encabezado y líneas: permiso `purchase-orders-update` y orden en Borrador. El modelo recibido debe ser
     * una PurchaseOrder (se comprueba con instanceof, por eso aquí no se declara su tipo en PHPDoc).
     */
    public function update(User $actor, Model $model): bool
    {
        return $this->updatePermission($actor, $model) && $model instanceof PurchaseOrder && $model->isEditable();
    }

    /** Nunca se elimina una orden de compra, para nadie: se anula con motivo (ver void()). */
    public function delete(User $actor, Model $model): bool
    {
        return false;
    }

    /** Sin eliminación no hay restauración: siempre se niega. */
    public function restore(User $actor, Model $model): bool
    {
        return false;
    }

    /** Revisar (paso previo a la aprobación): permiso `purchase-orders-process` y orden en Borrador. */
    public function review(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'process') && $order->status === PurchaseOrderStatus::Draft;
    }

    /**
     * Aprobar: no depende de permisos de rol. Puede el aprobador del proceso Administrativo (director o
     * reemplazo vigente, PurchaseOrderRules::isApprover()), con usuario activo y la orden en Revisada.
     */
    public function approve(User $actor, PurchaseOrder $order): bool
    {
        return $actor->status === UserStatus::Active && $order->status === PurchaseOrderStatus::Reviewed && $this->rules()->isApprover($actor);
    }

    /**
     * Enviar al proveedor, registrar recepciones y cerrar con faltantes: permiso `purchase-orders-process`
     * y orden que espera mercancía (Aprobada, Enviada o Recibida parcialmente; PurchaseOrderStatus::awaitsGoods()).
     */
    public function handleGoods(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'process') && $order->status->awaitsGoods();
    }

    /**
     * Devolver a Borrador: permiso `purchase-orders-reverse` y orden Revisada o Aprobada (antes de
     * enviarse al proveedor). Al devolver se anulan las firmas electrónicas que tuviera.
     */
    public function returnToDraft(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'reverse') && in_array($order->status, [PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved], true);
    }

    /**
     * Anular: permiso `purchase-orders-reverse` y orden en Borrador, Revisada, Aprobada o Enviada. Una
     * orden con recepciones (parcial o total) ya no se anula: se cierra con faltantes.
     */
    public function void(User $actor, PurchaseOrder $order): bool
    {
        return $this->can($actor, 'reverse')
            && in_array($order->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Reviewed, PurchaseOrderStatus::Approved, PurchaseOrderStatus::Sent], true);
    }

    /** Registrar una compra por caja menor (sin orden) para una requisición: permiso `purchase-orders-process`. */
    public function pettyCash(User $actor): bool
    {
        return $this->can($actor, 'process');
    }

    /** Reglas de aprobadores de órdenes (resueltas del contenedor en cada llamada). */
    private function rules(): PurchaseOrderRules
    {
        return app(PurchaseOrderRules::class);
    }
}

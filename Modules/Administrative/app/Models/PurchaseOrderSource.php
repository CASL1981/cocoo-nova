<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de requisición que cubre una línea de la orden de compra, con cuánto se pidió y cuánto llegó para ella.
 * Lo pedido y aún no recibido en órdenes vigentes no se vuelve a pedir; al cerrar con faltantes o anular, `quantity`
 * baja a lo recibido y el resto vuelve a "Por comprar". Excepción a la regla 5 (sin SoftDeletes, Userstamps ni factory).
 *
 * @property int $id
 * @property int $purchase_order_item_id
 * @property int $requisition_item_id
 * @property int $quantity
 * @property int $received_quantity
 * @property-read PurchaseOrderItem|null $purchaseOrderItem
 * @property-read RequisitionItem|null $requisitionItem
 */
final class PurchaseOrderSource extends Model
{
    protected $table = 'administrative_purchase_order_sources';

    protected $fillable = ['purchase_order_item_id', 'requisition_item_id', 'quantity', 'received_quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'received_quantity' => 'integer'];
    }

    /** @return BelongsTo<PurchaseOrderItem, $this> */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /** @return BelongsTo<RequisitionItem, $this> */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(RequisitionItem::class);
    }
}

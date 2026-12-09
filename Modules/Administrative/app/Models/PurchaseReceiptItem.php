<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Artículo y cantidad de una recepción, con la entrada al kardex que generó. Excepción a la regla 5 (sin
 * SoftDeletes, Userstamps ni factory): la auditoría la lleva la recepción.
 *
 * Tabla administrative_purchase_receipt_items.
 *
 * @property int $id
 * @property int $purchase_receipt_id
 * @property int|null $purchase_order_item_id Línea de la orden recibida; null en caja menor.
 * @property int|null $requisition_item_id Línea de requisición atendida (caja menor); null si la recepción es de una orden.
 * @property int|null $article_id null en líneas de descripción libre.
 * @property int $quantity Unidades recibidas.
 * @property int|null $kardex_movement_id Entrada al kardex generada; null si el artículo no es de inventario propio.
 * @property-read PurchaseReceipt|null $receipt
 * @property-read PurchaseOrderItem|null $purchaseOrderItem
 * @property-read Article|null $article
 */
final class PurchaseReceiptItem extends Model
{
    protected $table = 'administrative_purchase_receipt_items';

    protected $fillable = ['purchase_receipt_id', 'purchase_order_item_id', 'requisition_item_id', 'article_id', 'quantity', 'kardex_movement_id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /**
     * Recepción a la que pertenece (incluye eliminadas).
     *
     * @return BelongsTo<PurchaseReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id')->withTrashed();
    }

    /**
     * Línea de la orden recibida (null en caja menor).
     *
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * Artículo recibido (incluye eliminados).
     *
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
    }
}

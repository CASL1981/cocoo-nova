<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Artículo y cantidad de una entrega. Excepción a la regla 5 (como las líneas de la requisición): sin
 * SoftDeletes, Userstamps ni factory propia; la auditoría la lleva la entrega y el kardex la salida.
 *
 * @property int $id
 * @property int $delivery_id
 * @property int $requisition_item_id
 * @property int $quantity
 * @property int|null $kardex_movement_id
 * @property-read Delivery|null $delivery
 * @property-read RequisitionItem|null $requisitionItem
 */
final class DeliveryItem extends Model
{
    protected $table = 'administrative_delivery_items';

    protected $fillable = ['delivery_id', 'requisition_item_id', 'quantity', 'kardex_movement_id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /** @return BelongsTo<Delivery, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class)->withTrashed();
    }

    /** @return BelongsTo<RequisitionItem, $this> */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(RequisitionItem::class);
    }

    /** @return BelongsTo<KardexMovement, $this> */
    public function kardexMovement(): BelongsTo
    {
        return $this->belongsTo(KardexMovement::class);
    }
}

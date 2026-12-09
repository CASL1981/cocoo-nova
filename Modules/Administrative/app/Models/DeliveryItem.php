<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Artículo y cantidad de una entrega. Excepción a la regla 5 (como las líneas de la requisición): sin
 * SoftDeletes, Userstamps ni factory propia; la auditoría la lleva la entrega y el kardex la salida.
 *
 * Tabla administrative_delivery_items.
 *
 * @property int $id
 * @property int $delivery_id
 * @property int $requisition_item_id Línea de la requisición que se entrega.
 * @property int $quantity Unidades entregadas en esta entrega (positivas).
 * @property int|null $kardex_movement_id Salida del kardex generada; null si el artículo no es de inventario propio.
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

    /**
     * Entrega a la que pertenece (incluye eliminadas).
     *
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class)->withTrashed();
    }

    /**
     * Línea de la requisición que se entrega.
     *
     * @return BelongsTo<RequisitionItem, $this>
     */
    public function requisitionItem(): BelongsTo
    {
        return $this->belongsTo(RequisitionItem::class);
    }

    /**
     * Salida del kardex que descontó el inventario por esta línea (solo artículos de inventario propio).
     *
     * @return BelongsTo<KardexMovement, $this>
     */
    public function kardexMovement(): BelongsTo
    {
        return $this->belongsTo(KardexMovement::class);
    }
}

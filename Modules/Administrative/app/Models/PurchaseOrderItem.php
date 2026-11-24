<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\ServicePoint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Administrative\App\Support\RequisitionConsolidation;

/**
 * Línea de una orden de compra: un C.U. y un artículo (o una descripción libre). Excepción a la regla 5 (como las
 * líneas de la requisición): sin SoftDeletes, Userstamps ni factory; la auditoría la lleva la orden y su historial.
 * Valores en pesos enteros (RequisitionConsolidation::purchaseAmounts).
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int|null $service_point_id
 * @property int|null $article_id
 * @property string $description
 * @property string|null $unit
 * @property string|null $brand
 * @property int $quantity
 * @property string|null $list_price
 * @property string $unit_price
 * @property string $vat_rate
 * @property int $unit_vat
 * @property int $subtotal
 * @property int $vat_amount
 * @property int $total
 * @property int $received_quantity
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read ServicePoint|null $servicePoint
 * @property-read Article|null $article
 */
final class PurchaseOrderItem extends Model
{
    protected $table = 'administrative_purchase_order_items';

    protected $fillable = [
        'purchase_order_id', 'service_point_id', 'article_id', 'description', 'unit', 'brand', 'quantity', 'list_price',
        'unit_price', 'vat_rate', 'unit_vat', 'subtotal', 'vat_amount', 'total', 'received_quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'list_price' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'unit_vat' => 'integer',
            'subtotal' => 'integer',
            'vat_amount' => 'integer',
            'total' => 'integer',
            'received_quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    /** @return BelongsTo<ServicePoint, $this> */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class)->withTrashed();
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
    }

    /** @return HasMany<PurchaseOrderSource, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(PurchaseOrderSource::class);
    }

    /** Lo que falta por recibir del proveedor. */
    public function pendingQuantity(): int
    {
        return max(0, $this->quantity - $this->received_quantity);
    }

    /** Recalcula subtotal, IVA por unidad, IVA y total en pesos enteros (no guarda). */
    public function recalculate(): self
    {
        $amounts = RequisitionConsolidation::purchaseAmounts($this->quantity, (string) $this->unit_price, (string) $this->vat_rate);

        $this->unit_vat = $amounts['unit_vat'];
        $this->subtotal = $amounts['subtotal'];
        $this->vat_amount = $amounts['vat'];
        $this->total = $amounts['total'];

        return $this;
    }
}

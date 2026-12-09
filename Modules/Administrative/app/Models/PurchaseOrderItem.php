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
 * Tabla administrative_purchase_order_items.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int|null $service_point_id C.U. (sede) al que va la mercancía.
 * @property int|null $article_id null = línea con descripción libre.
 * @property string $description
 * @property string|null $unit
 * @property string|null $brand
 * @property int $quantity Unidades pedidas.
 * @property string|null $list_price Precio de la lista vigente al generar la línea (solo referencia; antes de IVA).
 * @property string $unit_price Precio unitario pactado antes de IVA (editable en Borrador).
 * @property string $vat_rate Tarifa de IVA en porcentaje (19 = 19 %).
 * @property int $unit_vat IVA por unidad en pesos, redondeado al peso siguiente.
 * @property int $subtotal quantity × unit_price, redondeado al peso.
 * @property int $vat_amount unit_vat × quantity.
 * @property int $total subtotal + vat_amount.
 * @property int $received_quantity Unidades ya recibidas en las recepciones.
 * @property int $released_quantity Faltante liberado: unidades que ya no se esperan del proveedor.
 * @property string|null $release_reason Motivo de la liberación del faltante.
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
        'released_quantity', 'release_reason',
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
            'released_quantity' => 'integer',
        ];
    }

    /**
     * Orden a la que pertenece la línea (incluye eliminadas).
     *
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    /**
     * C.U. (sede) destino de la línea.
     *
     * @return BelongsTo<ServicePoint, $this>
     */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class)->withTrashed();
    }

    /**
     * Artículo comprado (null en líneas de descripción libre).
     *
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
    }

    /**
     * Líneas de requisición que esta línea cubre, con la cantidad asignada a cada una.
     *
     * @return HasMany<PurchaseOrderSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(PurchaseOrderSource::class);
    }

    /**
     * Lo que falta por recibir del proveedor (sin el faltante liberado), nunca negativo:
     * pedido − recibido − liberado. Ej.: pidió 10, llegaron 6 y se liberaron 2 → falta 2.
     */
    public function pendingQuantity(): int
    {
        return max(0, $this->quantity - $this->received_quantity - $this->released_quantity);
    }

    /**
     * Recalcula subtotal, IVA por unidad, IVA y total en pesos enteros (no guarda; devuelve la misma línea).
     *
     * Fórmulas (RequisitionConsolidation::purchaseAmounts): subtotal = cantidad × precio redondeado al peso;
     * IVA por unidad = precio × tarifa / 100 redondeado SIEMPRE al peso siguiente; IVA = IVA por unidad × cantidad;
     * total = subtotal + IVA. Ej.: 3 × $1.050,50 al 19 % → subtotal $3.152, IVA por unidad $200, IVA $600,
     * total $3.752.
     */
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

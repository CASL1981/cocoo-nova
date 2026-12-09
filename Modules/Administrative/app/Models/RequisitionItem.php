<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\CharacteristicOption;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Administrative\App\Enums\RequisitionItemDeliveryStatus;
use Modules\Administrative\Database\Factories\RequisitionItemFactory;

/**
 * Línea de una requisición. Excepción a la regla 5 (como los ítems de pendientes): sin SoftDeletes ni
 * Userstamps; mientras la requisición está en borrador la línea se borra de verdad. La auditoría vive en
 * el historial de la requisición. Se escribe con ManageRequisitionLines (empleado), RequisitionReview
 * (director), RequisitionManagement (inicio de la gestión) y RequisitionDeliveries (entregas).
 *
 * Entrega (paso 9): lo aprobado se reparte al iniciar la gestión entre `stock_quantity` (sale del kardex) y
 * `purchase_quantity` (se compra). Lo pendiente es aprobado − entregado − no entregado. Se puede entregar lo de
 * inventario y lo comprado que ya llegó (`purchase_received_quantity`: recepción de la orden de compra o compra por
 * caja menor, paso 10); el resto queda Por comprar.
 *
 * Tabla administrative_requisition_items (un artículo una sola vez por requisición).
 *
 * @property int $id
 * @property int $requisition_id
 * @property int $article_id
 * @property int $requested_quantity Lo que pidió el empleado (máximo: tope mensual del artículo × meses del período).
 * @property int|null $approved_quantity Lo aprobado por el director (0..pedido); null = aún sin revisar.
 * @property string|null $observations Justificación del empleado; obligatoria si la línea supera el consumo esperado.
 * @property int|null $stock_quantity Congelado al iniciar la gestión: parte de lo aprobado que sale del inventario; null antes de la gestión.
 * @property int|null $purchase_quantity Congelado al iniciar la gestión: parte de lo aprobado que se compra; null antes de la gestión.
 * @property int $purchase_received_quantity Comprado que ya llegó para esta línea (recepción de OC o caja menor).
 * @property int $delivered_quantity Total entregado al empleado (suma de sus entregas).
 * @property int $not_delivered_quantity Unidades que se resolvieron como "No entregado" (con motivo).
 * @property string|null $not_delivered_reason Motivo de lo no entregado (requisition_not_delivered_reason).
 * @property RequisitionItemDeliveryStatus|null $delivery_status null = sin gestión o sin cantidad aprobada.
 * @property-read Requisition|null $requisition
 * @property-read Article|null $article
 */
final class RequisitionItem extends Model
{
    /** @use HasFactory<RequisitionItemFactory> */
    use HasFactory;

    /** Característica con los motivos de lo no entregado (Sin existencias, Descontinuado…). */
    public const NOT_DELIVERED_REASON_CHARACTERISTIC_CODE = 'requisition_not_delivered_reason';

    protected $table = 'administrative_requisition_items';

    protected $fillable = [
        'requisition_id', 'article_id', 'requested_quantity', 'approved_quantity', 'observations',
        'stock_quantity', 'purchase_quantity', 'purchase_received_quantity', 'delivered_quantity', 'not_delivered_quantity', 'not_delivered_reason', 'delivery_status',
    ];

    protected function casts(): array
    {
        return [
            'requested_quantity' => 'integer',
            'approved_quantity' => 'integer',
            'stock_quantity' => 'integer',
            'purchase_quantity' => 'integer',
            'purchase_received_quantity' => 'integer',
            'delivered_quantity' => 'integer',
            'not_delivered_quantity' => 'integer',
            'delivery_status' => RequisitionItemDeliveryStatus::class,
        ];
    }

    protected static function newFactory(): RequisitionItemFactory
    {
        return RequisitionItemFactory::new();
    }

    /**
     * Requisición a la que pertenece la línea.
     *
     * @return BelongsTo<Requisition, $this>
     */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(Requisition::class);
    }

    /**
     * Artículo pedido (incluye eliminados).
     *
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
    }

    /**
     * Entregas parciales de esta línea.
     *
     * @return HasMany<DeliveryItem, $this>
     */
    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    /**
     * Opciones de motivo de lo no entregado (activas, más la ya guardada aunque se haya inactivado). Texto => texto.
     *
     * @return array<string, string>
     */
    public static function notDeliveredReasonOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::NOT_DELIVERED_REASON_CHARACTERISTIC_CODE)->all();

        if ($keep !== null && $keep !== '' && ! isset($options[$keep])) {
            $options[$keep] = $keep;
        }

        return $options;
    }

    /**
     * Lo que falta resolver de la línea: aprobado − entregado − no entregado, nunca negativo (aprobado null = 0).
     * Ej.: aprobado 10, entregado 4, no entregado 1 → faltan 5.
     */
    public function remainingQuantity(): int
    {
        return max(0, (int) $this->approved_quantity - $this->delivered_quantity - $this->not_delivered_quantity);
    }

    /**
     * Lo que se puede entregar ya: lo de inventario más lo comprado que ya llegó (orden de compra o caja menor),
     * menos lo entregado, sin pasar de lo que falta.
     *
     * Fórmula: mín(faltante, máx(0, inventario congelado + comprado recibido − entregado)).
     * Ej.: aprobado 10 (inventario 6, compra 4), llegaron 2 de la compra y se entregaron 6 → mín(4, 6 + 2 − 6) = 2.
     */
    public function deliverableQuantity(): int
    {
        return min($this->remainingQuantity(), max(0, (int) $this->stock_quantity + $this->purchase_received_quantity - $this->delivered_quantity));
    }

    /**
     * Lo que falta y todavía hay que conseguir (comprar): se entrega cuando llegue.
     * Fórmula: faltante − entregable ya. Ej. anterior: 4 − 2 = 2 unidades por comprar.
     */
    public function toProcureQuantity(): int
    {
        return $this->remainingQuantity() - $this->deliverableQuantity();
    }

    /**
     * Recalcula el estado de entrega (no guarda). Las líneas sin cantidad aprobada no se entregan: quedan sin estado.
     *
     * Se evalúa en orden: aprobado 0 → sin estado; hay algo entregable ya → Pendiente; falta algo pero hay que
     * comprarlo → Por comprar; no falta nada y se entregó algo → Entregado; si no → No entregado.
     */
    public function syncDeliveryStatus(): self
    {
        $this->delivery_status = match (true) {
            (int) $this->approved_quantity === 0 => null,
            $this->deliverableQuantity() > 0 => RequisitionItemDeliveryStatus::Pending,
            $this->remainingQuantity() > 0 => RequisitionItemDeliveryStatus::ToPurchase,
            $this->delivered_quantity > 0 => RequisitionItemDeliveryStatus::Delivered,
            default => RequisitionItemDeliveryStatus::NotDelivered,
        };

        return $this;
    }
}

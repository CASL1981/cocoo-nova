<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\Provider;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\PurchaseOrderGroup;
use Modules\Administrative\App\Enums\PurchaseOrderStatus;
use Modules\Administrative\Database\Factories\PurchaseOrderFactory;

/**
 * Orden de compra a un proveedor administrativo (formato FO-400-28, paso 10).
 *
 * Reglas (decisiones del 2026-11-20):
 * - Se genera desde el consolidado por proveedor, categoría y período, una para Oficina Principal y otra para las
 *   farmacias (`recipient_group`), o se crea libre. Las líneas van por C.U. y cubren líneas de requisición
 *   (PurchaseOrderSource). Valores en pesos enteros; IVA por unidad redondeado al peso siguiente.
 * - Número: prefijo configurable + consecutivo sin reinicio anual, asignado al crear o al aprobar
 *   (AdministrativeSettings). Una orden con número no se borra: se anula con motivo.
 * - Revisan, envían y reciben quienes tienen purchase-orders-process; aprueba el director del proceso Administrativo
 *   (o su reemplazo vigente), igual que los proveedores administrativos.
 * - Escritura: GeneratePurchaseOrders, ManagePurchaseOrderLines, PurchaseOrderWorkflow y ReceivePurchases.
 *
 * @property int $id
 * @property string|null $number
 * @property int $provider_id
 * @property string $provider_name
 * @property string $provider_nit
 * @property int|null $period_id
 * @property string|null $category
 * @property PurchaseOrderGroup|null $recipient_group
 * @property CarbonImmutable $order_date
 * @property string|null $payment_condition
 * @property string|null $payment_term
 * @property string $delivery_place
 * @property string|null $delivery_time
 * @property string|null $observations
 * @property PurchaseOrderStatus $status
 * @property int $subtotal
 * @property int $vat_total
 * @property int $total
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $sent_by
 * @property CarbonImmutable|null $sent_at
 * @property string|null $sent_to
 * @property string|null $closing_reason
 * @property int|null $created_by
 * @property-read Provider|null $provider
 * @property-read Period|null $period
 * @property-read User|null $reviewer
 * @property-read User|null $approver
 * @property-read User|null $creator
 */
final class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'administrative_purchase_orders';

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'number', 'provider_id', 'provider_name', 'provider_nit', 'period_id', 'category', 'recipient_group', 'order_date',
        'payment_condition', 'payment_term', 'delivery_place', 'delivery_time', 'observations', 'status', 'subtotal',
        'vat_total', 'total', 'reviewed_by', 'reviewed_at', 'approved_by', 'approved_at', 'sent_by', 'sent_at', 'sent_to',
        'closing_reason',
    ];

    protected function casts(): array
    {
        return [
            'recipient_group' => PurchaseOrderGroup::class,
            'order_date' => 'immutable_date',
            'status' => PurchaseOrderStatus::class,
            'subtotal' => 'integer',
            'vat_total' => 'integer',
            'total' => 'integer',
            'reviewed_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): PurchaseOrderFactory
    {
        return PurchaseOrderFactory::new();
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class)->withTrashed();
    }

    /** @return BelongsTo<Period, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class)->withTrashed();
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /** @return HasMany<PurchaseOrderLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(PurchaseOrderLog::class);
    }

    /** @return HasMany<PurchaseReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Número visible, o "Borrador #id" mientras no tenga número (se asigna al aprobar). */
    public function displayNumber(): string
    {
        return $this->number ?? "Borrador #{$this->id}";
    }

    public function isEditable(): bool
    {
        return $this->status === PurchaseOrderStatus::Draft;
    }
}

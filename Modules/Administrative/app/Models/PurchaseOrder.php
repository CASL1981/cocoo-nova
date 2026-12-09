<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Contracts\Signable;
use App\Enums\SignatureStep;
use App\Models\ElectronicSignature;
use App\Models\Provider;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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
 * - Firma electrónica configurable (AdministrativeSettings::purchase_order_electronic_signature, apagada por defecto,
 *   decisión del 2026-11-24): encendida, Revisar y Aprobar se firman con contraseña y el PDF lleva el sello.
 *
 * Tabla administrative_purchase_orders.
 *
 * @property int $id
 * @property string|null $number Prefijo + consecutivo (AssignPurchaseOrderNumber); null mientras no se asigne.
 * @property int $provider_id
 * @property string $provider_name Copia del nombre del proveedor al crear la orden (snapshot).
 * @property string $provider_nit Copia del NIT al crear la orden (snapshot).
 * @property int|null $period_id Período de las requisiciones que cubre; null en una orden libre.
 * @property string|null $category Categoría de artículos; null en una orden libre.
 * @property PurchaseOrderGroup|null $recipient_group Oficina Principal o Farmacias; null en una orden libre.
 * @property CarbonImmutable $order_date
 * @property string|null $payment_condition Copiada de la vinculación administrativa del proveedor al crear.
 * @property string|null $payment_term Copiado de la vinculación administrativa del proveedor al crear.
 * @property string $delivery_place Por defecto CompanySettings::purchaseDeliveryPlace().
 * @property string|null $delivery_time Por defecto CompanySettings::purchase_delivery_time.
 * @property string|null $observations
 * @property PurchaseOrderStatus $status
 * @property int $subtotal Suma de los subtotales de las líneas (pesos enteros, antes de IVA).
 * @property int $vat_total Suma del IVA de las líneas (pesos enteros).
 * @property int $total subtotal + vat_total.
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $sent_by
 * @property CarbonImmutable|null $sent_at
 * @property string|null $sent_to Correo al que se envió (representante de ventas → jefe comercial → correo general).
 * @property string|null $closing_reason Motivo de la anulación o del cierre con faltantes.
 * @property int|null $created_by
 * @property-read Provider|null $provider
 * @property-read Period|null $period
 * @property-read User|null $reviewer
 * @property-read User|null $approver
 * @property-read User|null $creator
 * @property-read Collection<int, ElectronicSignature> $signatures
 */
final class PurchaseOrder extends Model implements Signable
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'administrative_purchase_orders';

    /** Toda orden nace en Borrador. */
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

    /**
     * Proveedor de la orden (incluye eliminados; los datos impresos salen del snapshot).
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class)->withTrashed();
    }

    /**
     * Período de requisiciones que cubre (null en órdenes libres).
     *
     * @return BelongsTo<Period, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class)->withTrashed();
    }

    /**
     * Líneas de la orden (C.U. × artículo).
     *
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * Historial de acciones de la orden.
     *
     * @return HasMany<PurchaseOrderLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(PurchaseOrderLog::class);
    }

    /**
     * Recepciones de mercancía registradas contra la orden.
     *
     * @return HasMany<PurchaseReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    /**
     * Usuario que revisó la orden.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /**
     * Usuario que aprobó la orden (director de Administrativo o su reemplazo).
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /**
     * Usuario que creó la orden (userstamp created_by).
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Firmas electrónicas de la orden (revisión y aprobación), si la firma está activa.
     *
     * @return MorphMany<ElectronicSignature, $this>
     */
    public function signatures(): MorphMany
    {
        return $this->morphMany(ElectronicSignature::class, 'signable');
    }

    /**
     * Firma vigente (no anulada) de un paso, la más reciente si hay varias, o null. Usa la relación signatures
     * (si no está cargada la consulta en ese momento).
     */
    public function signatureFor(SignatureStep $step): ?ElectronicSignature
    {
        return $this->signatures
            ->filter(fn (ElectronicSignature $signature): bool => $signature->step === $step && ! $signature->isVoided())
            ->sortByDesc('signed_at')
            ->first();
    }

    /**
     * Contenido que respaldan las firmas: proveedor, condiciones, totales y líneas (C.U., artículo, cantidad y precio).
     * No incluye el número (puede asignarse al aprobar, después de la revisión), el estado ni lo recibido o liberado.
     *
     * @return array<string, mixed>
     */
    public function signatureContent(): array
    {
        $items = $this->items()->orderBy('id')->get()->map(fn (PurchaseOrderItem $item): array => [
            'service_point_id' => $item->service_point_id, 'article_id' => $item->article_id, 'description' => $item->description,
            'unit' => $item->unit, 'brand' => $item->brand, 'quantity' => (int) $item->quantity,
            'unit_price' => (string) $item->unit_price, 'vat_rate' => (string) $item->vat_rate,
        ])->all();

        return [
            'provider_id' => $this->provider_id, 'provider_nit' => $this->provider_nit, 'period_id' => $this->period_id,
            'category' => $this->category, 'order_date' => $this->order_date->format('Y-m-d'),
            'payment_condition' => $this->payment_condition, 'payment_term' => $this->payment_term,
            'delivery_place' => $this->delivery_place, 'delivery_time' => $this->delivery_time, 'observations' => $this->observations,
            'subtotal' => (int) $this->subtotal, 'vat_total' => (int) $this->vat_total, 'total' => (int) $this->total,
            'items' => $items,
        ];
    }

    /** Descripción del documento firmado que se guarda en la evidencia de la firma y se muestra al verificarla. */
    public function signatureDescription(): string
    {
        return "FO-400-28 · Orden de compra {$this->displayNumber()} · {$this->provider_name}";
    }

    /**
     * Número visible, o "Borrador #id" mientras no tenga número (pasa cuando el parámetro asigna el número al
     * aprobar).
     */
    public function displayNumber(): string
    {
        return $this->number ?? "Borrador #{$this->id}";
    }

    /** Solo el Borrador permite editar encabezado, líneas y precios. */
    public function isEditable(): bool
    {
        return $this->status === PurchaseOrderStatus::Draft;
    }
}

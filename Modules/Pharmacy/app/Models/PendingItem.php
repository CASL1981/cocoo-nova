<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Models;

use App\Models\ServicePoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Pharmacy\App\Enums\PendingItemStatus;
use Modules\Pharmacy\App\Enums\PendingStatus;
use Modules\Pharmacy\Database\Factories\PendingItemFactory;
use Modules\Shopping\App\Models\Product;

/**
 * Ítem (detalle) de un pendiente de farmacia.
 *
 * Guarda un snapshot del producto para conservar el histórico aunque el catálogo cambie.
 * El destino se guarda como código de sede (no FK) para que la importación por archivo
 * use el código conocido por los usuarios.
 *
 * Excepción a la regla de modelos: no lleva SoftDeletes ni Userstamps (no hay auditoría
 * de ítems); eliminar un ítem lo borra definitivamente.
 *
 * Tabla: pharmacy_pending_items. Lo crea SavePendingItem (o la importación con
 * PendingItemImporter); lo gestionan AssignSentQuantity (enviado) y AssignTransferDocument (TB).
 *
 * Campos clave y cálculos:
 * - product_id: producto representativo del genérico (MIN(id) activo); product_name,
 *   generic_code, generic_name y brand son copia del catálogo al crear (no se recalculan).
 * - quantity: lo que pide la farmacia. send_quantity: total enviado por Oficina Principal
 *   (nulo = nada asignado). Lo que falta enviar = quantity − send_quantity.
 *   Ejemplo: pide 10, enviado 6 → Parcial, faltan 4; enviado 10 → Cumplido.
 * - number_day: días calendario entre la creación del ítem y date_send, calculado solo al
 *   quedar Cumplido (nulo en otro estado). Ejemplo: creado 01/10, enviado 05/10 → 4.
 * - doc_number: número TB del ERP (u orden de compra); solo se asigna a ítems Cumplidos.
 * - circular_number: circular del agotado activo con el mismo generic_code, si lo había
 *   al guardar (en ese caso status = Agotado).
 * - status: por defecto 'unreviewed' (Sin revisión) en la base de datos; ver PendingItemStatus.
 *
 * @property int $id
 * @property int $pending_id
 * @property int $product_id
 * @property string $product_name
 * @property string $generic_code
 * @property string $generic_name
 * @property string|null $brand
 * @property string $destination_code
 * @property int $quantity
 * @property int|null $send_quantity
 * @property CarbonImmutable|null $date_send
 * @property int $load_assigned_quantity Parte del enviado descontada del saldo de la carga load_assigned_at; es lo único que se devuelve al corregir.
 * @property CarbonImmutable|null $load_assigned_at Momento de importación de esa carga (InventoryBalance::currentLoadAt()).
 * @property string|null $doc_number
 * @property int|null $number_day
 * @property string|null $circular_number
 * @property string|null $observations
 * @property PendingItemStatus $status
 * @property CarbonImmutable $created_at
 * @property-read Pending|null $pending
 * @property-read Product|null $product
 * @property-read ServicePoint|null $destination
 */
final class PendingItem extends Model
{
    /** @use HasFactory<PendingItemFactory> */
    use HasFactory;

    protected $table = 'pharmacy_pending_items';

    protected $fillable = [
        'pending_id', 'product_id', 'product_name', 'generic_code', 'generic_name', 'brand',
        'destination_code', 'quantity', 'send_quantity', 'date_send', 'load_assigned_quantity', 'load_assigned_at', 'doc_number', 'number_day',
        'circular_number', 'observations', 'status',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'send_quantity' => 'integer',
            'number_day' => 'integer',
            'date_send' => 'date',
            'load_assigned_quantity' => 'integer',
            'load_assigned_at' => 'datetime',
            'status' => PendingItemStatus::class,
        ];
    }

    protected static function newFactory(): PendingItemFactory
    {
        return PendingItemFactory::new();
    }

    /**
     * Encabezado del pendiente. Sin withTrashed(): si el pendiente está eliminado la relación
     * devuelve null (las Policies y scopeAssignable() lo tratan como no gestionable).
     *
     * @return BelongsTo<Pending, $this>
     */
    public function pending(): BelongsTo
    {
        return $this->belongsTo(Pending::class);
    }

    /**
     * Producto del catálogo; incluye eliminados para no perder el histórico.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * Sede destino resuelta por código (relación sin FK en la base de datos).
     *
     * @return BelongsTo<ServicePoint, $this>
     */
    public function destination(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'destination_code', 'code')->withTrashed();
    }

    /**
     * El ítem ya tuvo gestión de Oficina Principal: cambió de su estado inicial (Sin revisión o Agotado), tiene
     * enviado o tiene TB. Un pendiente con ítems así no se reabre (decisión del 2026-12-09), porque al editarlos
     * se perdería la trazabilidad de lo enviado y del saldo descontado.
     * Ej.: ítem Cumplido con enviado 10 y TB 123 → true; ítem Sin revisión sin enviado → false.
     */
    public function hasOperations(): bool
    {
        return ! in_array($this->status, [PendingItemStatus::Unreviewed, PendingItemStatus::OutOfStock], true)
            || ($this->send_quantity ?? 0) > 0
            || $this->doc_number !== null;
    }

    /** Agotado es un estado definitivo: el ítem ya no se edita. */
    public function isOutOfStock(): bool
    {
        return $this->status === PendingItemStatus::OutOfStock;
    }

    /**
     * Ítems que Oficina Principal puede asignar: Sin revisión, Pendiente o Parcial
     * de pendientes Terminados (los Agotados y Cumplidos no se distribuyen).
     * Un pendiente Activo (farmacia aún lo arma) o eliminado excluye todos sus ítems.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (PendingItemStatus $status) => $status->value, PendingItemStatus::assignable()))
            ->whereHas('pending', fn (Builder $pending) => $pending->where('status', PendingStatus::Finished));
    }

    /**
     * Mismo criterio de scopeAssignable() para un ítem ya cargado. Requiere la relación
     * pending cargada con with()/load() (la carga diferida está prohibida fuera de producción).
     */
    public function isAssignable(): bool
    {
        return in_array($this->status, PendingItemStatus::assignable(), true)
            && $this->pending?->status === PendingStatus::Finished;
    }
}

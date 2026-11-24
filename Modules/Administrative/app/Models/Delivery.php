<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\CharacteristicOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\Database\Factories\DeliveryFactory;

/**
 * Entrega de una requisición al empleado (paso 9) y su recibido.
 *
 * Reglas (decisiones del 2026-11-20):
 * - Las registra Administrativa (supply-periods-process); los artículos de inventario descuentan el kardex.
 * - No hay recibido automático: los despachos a sedes lejanas tardan según el transporte. Mientras el
 *   empleado tenga una entrega sin confirmar (`received_at` vacío) no puede crear ni enviar otra requisición.
 * - El empleado confirma (con o sin novedad); Administrativa puede registrar el recibido por él, con observación.
 *
 * @property int $id
 * @property int $requisition_id
 * @property CarbonImmutable $delivered_on
 * @property string|null $observations
 * @property CarbonImmutable|null $received_at
 * @property int|null $received_by
 * @property bool $received_on_behalf
 * @property string|null $receipt_issue
 * @property string|null $receipt_observations
 * @property int|null $created_by
 * @property-read Requisition|null $requisition
 * @property-read User|null $receiver
 * @property-read User|null $creator
 */
final class Delivery extends Model
{
    /** @use HasFactory<DeliveryFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica con las novedades del recibido (Cantidad diferente, Artículo dañado…). */
    public const RECEIPT_ISSUE_CHARACTERISTIC_CODE = 'requisition_receipt_issue';

    protected $table = 'administrative_deliveries';

    protected $fillable = [
        'requisition_id', 'delivered_on', 'observations', 'received_at', 'received_by', 'received_on_behalf',
        'receipt_issue', 'receipt_observations',
    ];

    protected function casts(): array
    {
        return [
            'delivered_on' => 'immutable_date',
            'received_at' => 'immutable_datetime',
            'received_on_behalf' => 'boolean',
        ];
    }

    protected static function newFactory(): DeliveryFactory
    {
        return DeliveryFactory::new();
    }

    /** @return BelongsTo<Requisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(Requisition::class)->withTrashed();
    }

    /** @return HasMany<DeliveryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isReceived(): bool
    {
        return $this->received_at !== null;
    }

    /**
     * Entregas sin confirmar de un empleado.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePendingReceiptOf(Builder $query, int $userId): Builder
    {
        return $query->whereNull('received_at')->whereHas('requisition', fn (Builder $q) => $q->where('user_id', $userId));
    }

    /**
     * Opciones de novedad del recibido (activas, más la ya guardada).
     *
     * @return array<string, string>
     */
    public static function receiptIssueOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::RECEIPT_ISSUE_CHARACTERISTIC_CODE)->all();

        if ($keep !== null && $keep !== '' && ! isset($options[$keep])) {
            $options[$keep] = $keep;
        }

        return $options;
    }
}

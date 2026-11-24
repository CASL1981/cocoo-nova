<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\KardexMovementType;
use Modules\Administrative\Database\Factories\KardexMovementFactory;

/**
 * Movimiento del kardex de un artículo de inventario propio.
 *
 * Solo se escribe con RegisterKardexMovement: no se edita ni se elimina. Un error se corrige con
 * una anulación (movimiento contrario que apunta al original en voided_movement_id).
 *
 * @property int $id
 * @property int $article_id
 * @property CarbonImmutable $moved_on
 * @property KardexMovementType $type
 * @property int $quantity
 * @property int $balance
 * @property string|null $observations
 * @property int|null $received_by
 * @property int|null $voided_movement_id
 * @property int|null $created_by
 * @property-read Article|null $article
 * @property-read User|null $receiver
 * @property-read User|null $creator
 * @property-read self|null $voidedMovement
 * @property-read self|null $voidingMovement
 */
final class KardexMovement extends Model
{
    /** @use HasFactory<KardexMovementFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'administrative_kardex_movements';

    protected $fillable = [
        'article_id', 'moved_on', 'type', 'quantity', 'balance', 'observations', 'received_by',
        'source_type', 'source_id', 'voided_movement_id',
    ];

    protected function casts(): array
    {
        return [
            'moved_on' => 'immutable_date',
            'type' => KardexMovementType::class,
            'quantity' => 'integer',
            'balance' => 'integer',
        ];
    }

    protected static function newFactory(): KardexMovementFactory
    {
        return KardexMovementFactory::new();
    }

    /** @return BelongsTo<Article, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class)->withTrashed();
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

    /**
     * Movimiento original que esta anulación corrige.
     *
     * @return BelongsTo<self, $this>
     */
    public function voidedMovement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'voided_movement_id');
    }

    /**
     * Anulación que corrige este movimiento, si existe.
     *
     * @return HasOne<self, $this>
     */
    public function voidingMovement(): HasOne
    {
        return $this->hasOne(self::class, 'voided_movement_id');
    }

    /** Cantidad que entra (columna Entradas), o null si el movimiento resta. */
    public function inQuantity(): ?int
    {
        return $this->quantity > 0 ? $this->quantity : null;
    }

    /** Cantidad que sale (columna Salidas, en positivo), o null si el movimiento suma. */
    public function outQuantity(): ?int
    {
        return $this->quantity < 0 ? -$this->quantity : null;
    }
}

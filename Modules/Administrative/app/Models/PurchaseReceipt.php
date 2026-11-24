<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Recepción de mercancía (paso 10): de una orden de compra o de una compra por caja menor sin orden
 * (`petty_cash`, con el valor pagado). Los artículos de kardex generan su entrada; lo recibido queda listo para
 * entregar en las requisiciones. La escribe solo ReceivePurchases (sin factory).
 *
 * @property int $id
 * @property int|null $purchase_order_id
 * @property bool $petty_cash
 * @property CarbonImmutable $received_on
 * @property string|null $document_number
 * @property int|null $amount_paid
 * @property string|null $observations
 * @property int|null $created_by
 * @property-read PurchaseOrder|null $purchaseOrder
 * @property-read User|null $creator
 */
final class PurchaseReceipt extends Model
{
    use SoftDeletes, Userstamps;

    protected $table = 'administrative_purchase_receipts';

    protected $fillable = ['purchase_order_id', 'petty_cash', 'received_on', 'document_number', 'amount_paid', 'observations'];

    protected function casts(): array
    {
        return [
            'petty_cash' => 'boolean',
            'received_on' => 'immutable_date',
            'amount_paid' => 'integer',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    /** @return HasMany<PurchaseReceiptItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}

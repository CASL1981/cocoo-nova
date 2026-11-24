<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\PurchaseOrderLogAction;

/**
 * Registro del historial de una orden de compra: quién hizo qué, cuándo y con qué comentario. Sin factory: solo
 * lo escribe PurchaseOrderWorkflow (y las demás acciones de la orden).
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property PurchaseOrderLogAction $action
 * @property string|null $comment
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $creator
 */
final class PurchaseOrderLog extends Model
{
    use SoftDeletes, Userstamps;

    protected $table = 'administrative_purchase_order_logs';

    protected $fillable = ['purchase_order_id', 'action', 'comment'];

    protected function casts(): array
    {
        return ['action' => PurchaseOrderLogAction::class];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\App\Enums\RequisitionLogAction;
use Modules\Administrative\Database\Factories\RequisitionLogFactory;

/**
 * Registro del historial de una requisición: quién hizo qué, cuándo y con qué comentario.
 *
 * @property int $id
 * @property int $requisition_id
 * @property RequisitionLogAction $action
 * @property string|null $comment
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $creator
 */
final class RequisitionLog extends Model
{
    /** @use HasFactory<RequisitionLogFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $table = 'administrative_requisition_logs';

    protected $fillable = ['requisition_id', 'action', 'comment'];

    protected function casts(): array
    {
        return ['action' => RequisitionLogAction::class];
    }

    protected static function newFactory(): RequisitionLogFactory
    {
        return RequisitionLogFactory::new();
    }

    /** @return BelongsTo<Requisition, $this> */
    public function requisition(): BelongsTo
    {
        return $this->belongsTo(Requisition::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}

<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\Database\Factories\UserAssignmentFactory;

/**
 * Titularidad de un usuario del sistema por un empleado (tabla hr_user_assignments). La escribe EmployeeUserAccount:
 * al enlazar el usuario (reason = link) y al traspasar el correo institucional al reemplazo (reason = transfer).
 * Sirve para saber quién era el titular cuando se hizo algo con un usuario que pasó de una persona a otra.
 *
 * @property int $user_id
 * @property int $employee_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property string $reason
 */
final class UserAssignment extends Model
{
    /** @use HasFactory<UserAssignmentFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    public const REASON_LINK = 'link';

    public const REASON_TRANSFER = 'transfer';

    protected $table = 'hr_user_assignments';

    protected $fillable = ['user_id', 'employee_id', 'started_at', 'ended_at', 'reason'];

    protected static function newFactory(): UserAssignmentFactory
    {
        return UserAssignmentFactory::new();
    }

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}

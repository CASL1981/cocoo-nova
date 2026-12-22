<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Sales\App\Enums\CustomerContactRole;

/**
 * Contacto de pedidos o de facturación electrónica de una versión (tabla sales_customer_contacts).
 * Parte inmutable de la versión: sin SoftDeletes ni Userstamps (excepción a la regla 5).
 *
 * @property int $id
 * @property int $customer_version_id
 * @property CustomerContactRole $role
 * @property string|null $name
 * @property string|null $job_title
 * @property string|null $phone
 * @property string|null $email
 */
final class CustomerContact extends Model
{
    protected $table = 'sales_customer_contacts';

    protected $fillable = ['customer_version_id', 'role', 'name', 'job_title', 'phone', 'email'];

    protected function casts(): array
    {
        return ['role' => CustomerContactRole::class];
    }

    /** @return BelongsTo<CustomerVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CustomerVersion::class, 'customer_version_id');
    }
}

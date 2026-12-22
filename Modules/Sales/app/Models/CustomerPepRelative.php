<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Enums\IdentityDocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Familiar del grupo básico familiar como PEP, o persona PEP con quien el cliente tiene relación (Es PEP, cargo y
 * fin del cargo). En ambos formatos de clientes (natural y jurídica). Tabla sales_customer_pep_relatives, sin
 * SoftDeletes ni Userstamps.
 *
 * @property int $id
 * @property int $customer_version_id
 * @property IdentityDocumentType $document_type
 * @property string $identification
 * @property string $name
 * @property string $relationship
 * @property bool $is_pep
 * @property string|null $public_office
 * @property CarbonImmutable|null $pep_ends_on Vacía = cargo vigente.
 * @property-read CustomerVersion $version
 */
final class CustomerPepRelative extends Model
{
    protected $table = 'sales_customer_pep_relatives';

    protected $fillable = ['customer_version_id', 'document_type', 'identification', 'name', 'relationship', 'is_pep', 'public_office', 'pep_ends_on'];

    protected function casts(): array
    {
        return ['document_type' => IdentityDocumentType::class, 'is_pep' => 'boolean', 'pep_ends_on' => 'date'];
    }

    /** @return BelongsTo<CustomerVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CustomerVersion::class, 'customer_version_id');
    }
}

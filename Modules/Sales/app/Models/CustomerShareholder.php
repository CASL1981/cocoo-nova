<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Enums\IdentityDocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Accionista, propietario o consorciado con 5 % o más de un cliente persona jurídica (sales_customer_shareholders).
 * Sin SoftDeletes ni Userstamps: eliminar borra la fila (solo en Borrador).
 *
 * @property int $id
 * @property int $customer_version_id
 * @property IdentityDocumentType $document_type
 * @property string $identification
 * @property string $name
 * @property string|null $legal_representative_name
 * @property string|null $legal_representative_identification
 * @property string|null $ownership_percentage Vacío = no informado (socios de la carga inicial).
 * @property-read CustomerVersion $version
 */
final class CustomerShareholder extends Model
{
    protected $table = 'sales_customer_shareholders';

    /** Participación mínima que se registra (nota del formato). */
    public const MIN_OWNERSHIP_PERCENTAGE = 5;

    protected $fillable = [
        'customer_version_id', 'document_type', 'identification', 'name',
        'legal_representative_name', 'legal_representative_identification', 'ownership_percentage',
    ];

    protected function casts(): array
    {
        return ['document_type' => IdentityDocumentType::class, 'ownership_percentage' => 'decimal:2'];
    }

    /** @return BelongsTo<CustomerVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CustomerVersion::class, 'customer_version_id');
    }
}

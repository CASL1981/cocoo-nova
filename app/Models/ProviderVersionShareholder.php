<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IdentityDocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Propietario, consorciado o accionista con participación de 5 % o más (persona jurídica).
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): parte de la foto de la versión;
 * solo se agrega o elimina mientras la versión está en Borrador.
 *
 * Tabla: provider_version_shareholders. Escritura en ManageProviderVersionLines::addShareholder():
 * cada accionista entre 5 % y 100 %, y la suma de todos ≤ 100 % (ej. 60 % + 30 % + 10 % = 100 % es válido).
 *
 * @property int $id
 * @property int $provider_version_id
 * @property IdentityDocumentType $document_type Con NIT el accionista es persona jurídica y exige representante legal.
 * @property string $identification Documento alfanumérico.
 * @property string $name
 * @property string|null $legal_representative_name Solo si el accionista tiene NIT (obligatorio en ese caso).
 * @property string|null $legal_representative_identification Cédula del representante; solo con NIT.
 * @property string $ownership_percentage Porcentaje de participación con 2 decimales (ej. "33.33").
 * @property-read ProviderVersion $version
 */
final class ProviderVersionShareholder extends Model
{
    /**
     * Participación mínima (en %) que obliga a registrar al accionista: con menos de 5 % no se registra.
     * La valida el formulario; el tope total de 100 % lo valida ManageProviderVersionLines.
     */
    public const MIN_OWNERSHIP_PERCENTAGE = 5;

    protected $fillable = [
        'provider_version_id', 'document_type', 'identification', 'name',
        'legal_representative_name', 'legal_representative_identification', 'ownership_percentage',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => IdentityDocumentType::class,
            'ownership_percentage' => 'decimal:2',
        ];
    }

    /**
     * Versión del formato a la que pertenece el accionista.
     *
     * @return BelongsTo<ProviderVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProviderVersion::class, 'provider_version_id');
    }
}

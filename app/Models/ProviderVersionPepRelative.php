<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IdentityDocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Familiar del grupo básico familiar como PEP (padres, cónyuge, suegros, hijos, yerno/nuera,
 * abuelos, hermanos, cuñados o nietos): documento, nombres y parentesco.
 *
 * Persona natural (FO-300-01 V10): la tabla también lleva Es PEP, cargo y fin del cargo, y la
 * persona PEP con quien el proveedor "tiene relación" es una fila más (is_pep = true). Persona
 * jurídica (FO-300-37 V11): solo los datos básicos; la relación PEP va en la versión (pep_relation_*).
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): parte de la foto de la versión;
 * solo se agrega o elimina mientras la versión está en Borrador.
 *
 * Tabla: provider_version_pep_relatives. Escritura en ManageProviderVersionLines::addPepRelative().
 *
 * @property int $id
 * @property int $provider_version_id
 * @property IdentityDocumentType|null $document_type
 * @property string|null $identification
 * @property string $name Nombres y apellidos del familiar.
 * @property string $relationship Parentesco (texto de la característica provider_relationship).
 * @property bool $is_pep Solo natural: el familiar es PEP; en jurídica siempre false.
 * @property string|null $public_office Solo natural con is_pep: cargo público del familiar.
 * @property CarbonImmutable|null $pep_ends_on Solo natural con is_pep: fin del cargo; null = vigente.
 * @property-read ProviderVersion $version
 */
final class ProviderVersionPepRelative extends Model
{
    protected $fillable = [
        'provider_version_id', 'document_type', 'identification', 'name', 'relationship',
        'is_pep', 'public_office', 'pep_ends_on',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => IdentityDocumentType::class,
            'is_pep' => 'boolean',
            'pep_ends_on' => 'date',
        ];
    }

    /**
     * Versión del formato a la que pertenece el familiar.
     *
     * @return BelongsTo<ProviderVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProviderVersion::class, 'provider_version_id');
    }
}

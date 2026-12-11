<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anexo de una versión del formato FO-300-01, guardado en el disco privado "local".
 *
 * Excepción a la regla 5 (sin SoftDeletes ni Userstamps): registra quién lo cargó en
 * uploaded_by. Una actualización copia la referencia (el archivo es inmutable), por lo que
 * eliminar el anexo de un Borrador solo borra el archivo si ninguna otra versión lo usa.
 *
 * Tabla: provider_version_documents.
 *
 * @property int $id
 * @property int $provider_version_id
 * @property string $type Tipo de anexo: texto de la característica provider_document_type.
 * @property string $path Ruta en el disco DISK (providers/{id del proveedor}/…); puede compartirse entre versiones.
 * @property string $original_name Nombre con que se cargó el archivo (máximo 255 caracteres).
 * @property CarbonImmutable|null $issued_on Fecha de expedición; solo para el certificado de cámara de comercio.
 * @property int|null $uploaded_by Usuario que cargó el archivo.
 * @property CarbonImmutable $created_at
 * @property-read ProviderVersion $version
 */
final class ProviderVersionDocument extends Model
{
    /** Disco de los anexos: privado, se descargan solo tras autorizar. */
    public const DISK = 'local';

    /** Característica con los tipos de anexo (RUT, cámara de comercio...): la administran los usuarios. */
    public const TYPE_CHARACTERISTIC_CODE = 'provider_document_type';

    /**
     * Opción de la característica que exige fecha de expedición y vence a los 3 meses. La regla
     * depende de este nombre: si se renombra la opción en Características, se pierde el control.
     */
    public const CHAMBER_OF_COMMERCE_TYPE = 'Certificado de existencia y representación legal';

    /** Vigencia máxima del certificado de existencia y representación legal, en meses. */
    public const CHAMBER_OF_COMMERCE_VALIDITY_MONTHS = 3;

    protected $fillable = ['provider_version_id', 'type', 'path', 'original_name', 'issued_on', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
        ];
    }

    /**
     * Versión del formato a la que pertenece el anexo.
     *
     * @return BelongsTo<ProviderVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ProviderVersion::class, 'provider_version_id');
    }

    /**
     * Usuario que cargó el archivo.
     *
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * El tipo de anexo exige fecha de expedición para controlar su vigencia (cámara de comercio).
     * Compara el texto exacto (mayúsculas y tildes incluidas) con CHAMBER_OF_COMMERCE_TYPE.
     */
    public static function requiresIssueDate(?string $type): bool
    {
        return $type === self::CHAMBER_OF_COMMERCE_TYPE;
    }

    /**
     * El certificado de cámara de comercio supera la vigencia máxima de 3 meses.
     *
     * Vencido si fecha de expedición + 3 meses es anterior a hoy. Ej.: expedido el 10/01/2026 → vigente
     * hasta el 10/04/2026 inclusive; vencido desde el 11/04/2026. Otros tipos de anexo, o sin fecha, nunca vencen.
     * Sin desbordar el mes: expedido el 30/11/2026 → vigente hasta el 28/02/2027 (no hasta el 02/03/2027).
     */
    public function isExpired(): bool
    {
        return self::requiresIssueDate($this->type)
            && $this->issued_on !== null
            && $this->issued_on->addMonthsNoOverflow(self::CHAMBER_OF_COMMERCE_VALIDITY_MONTHS)->lt(today());
    }
}

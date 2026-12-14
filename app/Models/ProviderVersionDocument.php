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
 * @property CarbonImmutable|null $issued_on Fecha del documento (expedición); solo cámara de comercio y RUT.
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

    /**
     * Opción del RUT (2026-12-11): exige la fecha del documento, solo se carga en PDF y vence a los
     * RUT_VALIDITY_DAYS días. Como la cámara de comercio, la regla depende de este nombre exacto.
     */
    public const RUT_TYPE = 'Registro único tributario (RUT)';

    /** Vigencia máxima del RUT, en días. */
    public const RUT_VALIDITY_DAYS = 30;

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
     * El tipo de anexo exige la fecha del documento para controlar su vigencia: cámara de comercio y RUT.
     * Compara el texto exacto (mayúsculas y tildes incluidas) con CHAMBER_OF_COMMERCE_TYPE y RUT_TYPE.
     */
    public static function requiresIssueDate(?string $type): bool
    {
        return in_array($type, [self::CHAMBER_OF_COMMERCE_TYPE, self::RUT_TYPE], true);
    }

    /** El tipo de anexo solo se acepta en PDF (2026-12-11): cámara de comercio y RUT. */
    public static function requiresPdf(?string $type): bool
    {
        return self::requiresIssueDate($type);
    }

    /**
     * Último día de vigencia según el tipo, o null si no vence (otro tipo o sin fecha).
     * - Cámara de comercio: fecha + 3 meses sin desbordar el mes (10/01/2026 → 10/04/2026; 30/11/2026 → 28/02/2027).
     * - RUT: fecha + 30 días (01/12/2026 → 31/12/2026).
     */
    public function validUntil(): ?CarbonImmutable
    {
        if ($this->issued_on === null) {
            return null;
        }

        return match ($this->type) {
            self::CHAMBER_OF_COMMERCE_TYPE => $this->issued_on->addMonthsNoOverflow(self::CHAMBER_OF_COMMERCE_VALIDITY_MONTHS),
            self::RUT_TYPE => $this->issued_on->addDays(self::RUT_VALIDITY_DAYS),
            default => null,
        };
    }

    /**
     * El documento ya no estaba vigente en la fecha de referencia: la de envío del FO-300-01 a verificación
     * (2026-12-11) o, si aún no se envía (Borrador), hoy. Así un formato enviado no se vuelve vencido con el paso
     * del tiempo. Ej.: RUT del 01/11/2026 y formato enviado el 05/12/2026 → vencido (vigente hasta el 01/12/2026).
     */
    public function isExpired(?CarbonImmutable $reference = null): bool
    {
        $validUntil = $this->validUntil();

        return $validUntil !== null && $validUntil->lt(($reference ?? today())->startOfDay());
    }

    /**
     * Mensaje del anexo vencido para la ficha, o null si está vigente.
     * Ej.: "Vencido: el RUT vence a los 30 días de su fecha (vigente hasta el 01/12/2026). Carga uno reciente."
     */
    public function expiryMessage(?CarbonImmutable $reference = null): ?string
    {
        if (! $this->isExpired($reference)) {
            return null;
        }

        $rule = $this->type === self::RUT_TYPE
            ? 'el RUT vence a los '.self::RUT_VALIDITY_DAYS.' días de su fecha'
            : 'la cámara de comercio vence a los '.self::CHAMBER_OF_COMMERCE_VALIDITY_MONTHS.' meses de su fecha';

        return "Vencido: {$rule} (vigente hasta el {$this->validUntil()?->format('d/m/Y')}). Carga uno reciente.";
    }
}

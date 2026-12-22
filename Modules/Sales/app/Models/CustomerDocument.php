<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anexo de una versión del formato de clientes (sales_customer_documents), guardado en el disco privado.
 * Tipos = opciones de la característica customer_document_type. La cámara de comercio exige su fecha y solo
 * PDF: vence a los 3 meses (nota del formato); el vencimiento solo informa.
 *
 * @property int $id
 * @property int $customer_version_id
 * @property string $type
 * @property string $path
 * @property string $original_name
 * @property CarbonImmutable|null $issued_on
 * @property int|null $uploaded_by Null = el cliente desde el enlace de actualización (fase 3).
 * @property CarbonImmutable $created_at
 * @property-read CustomerVersion $version
 * @property-read User|null $uploader
 */
final class CustomerDocument extends Model
{
    protected $table = 'sales_customer_documents';

    /** Disco privado: los anexos tienen datos personales y no llevan URL pública. */
    public const DISK = 'local';

    public const TYPE_CHARACTERISTIC_CODE = 'customer_document_type';

    /** Nombre fijo de la opción de cámara de comercio: de él dependen la fecha obligatoria y la vigencia. */
    public const CHAMBER_OF_COMMERCE_TYPE = 'Certificado de existencia y representación legal';

    public const CHAMBER_OF_COMMERCE_VALIDITY_MONTHS = 3;

    protected $fillable = ['customer_version_id', 'type', 'path', 'original_name', 'issued_on', 'uploaded_by'];

    protected function casts(): array
    {
        return ['issued_on' => 'date'];
    }

    /** @return BelongsTo<CustomerVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CustomerVersion::class, 'customer_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** El tipo exige la fecha del documento y solo PDF (cámara de comercio). */
    public static function requiresIssueDate(?string $type): bool
    {
        return $type === self::CHAMBER_OF_COMMERCE_TYPE;
    }

    /** Fin de la vigencia (solo cámara de comercio con fecha). */
    public function validUntil(): ?CarbonImmutable
    {
        return $this->issued_on !== null && self::requiresIssueDate($this->type)
            ? $this->issued_on->addMonthsNoOverflow(self::CHAMBER_OF_COMMERCE_VALIDITY_MONTHS)
            : null;
    }

    /** Aviso de vencimiento frente a la fecha de referencia (hoy si no se indica); null si sigue vigente. */
    public function expiryMessage(?CarbonImmutable $reference = null): ?string
    {
        $validUntil = $this->validUntil();

        if ($validUntil === null || ! $validUntil->lt(($reference ?? CarbonImmutable::today())->startOfDay())) {
            return null;
        }

        return 'Vencido: la cámara de comercio vence a los '.self::CHAMBER_OF_COMMERCE_VALIDITY_MONTHS.' meses de su fecha (vigente hasta el '.$validUntil->format('d/m/Y').'). Carga uno reciente.';
    }
}

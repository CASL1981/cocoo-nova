<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Soporte de una reevaluación (ej. certificado de la ARL para el criterio de SG-SST), en el disco privado. Excepción a
 * la regla 5 (sin SoftDeletes ni Userstamps): se agrega o quita mientras la reevaluación está en Borrador.
 *
 * Tabla administrative_reevaluation_documents.
 *
 * @property int $id
 * @property int $reevaluation_id
 * @property string $description Qué soporta el archivo.
 * @property string $path Ruta del archivo en el disco DISK.
 * @property string $original_name Nombre con el que se subió (para la descarga).
 * @property int|null $uploaded_by Usuario que lo cargó.
 * @property-read User|null $uploader
 */
final class ReevaluationDocument extends Model
{
    /** Disco privado (no público): los soportes solo se descargan a través de la aplicación. */
    public const DISK = 'local';

    protected $table = 'administrative_reevaluation_documents';

    protected $fillable = ['reevaluation_id', 'description', 'path', 'original_name', 'uploaded_by'];

    /**
     * Reevaluación a la que pertenece el soporte.
     *
     * @return BelongsTo<Reevaluation, $this>
     */
    public function reevaluation(): BelongsTo
    {
        return $this->belongsTo(Reevaluation::class);
    }

    /**
     * Usuario que cargó el soporte.
     *
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\Duplicable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Crea una copia directa de un registro (botón "Duplicar" de los listados).
 *
 * La copia no hereda la auditoría ni la eliminación del original: Userstamps
 * registra como creador a quien duplica. El detalle (relaciones hijas) nunca se copia.
 * Las reglas propias de cada modelo viven en Duplicable::prepareDuplicate().
 */
final class DuplicateRecord
{
    /** Columnas que la copia no hereda (replicate() ya excluye id, created_at y updated_at). */
    private const EXCLUDED_COLUMNS = ['created_by', 'updated_by', 'deleted_by', 'deleted_at'];

    /**
     * Duplica el registro y guarda la copia.
     *
     * Pasos: replicate() copia los atributos sin id, marcas de tiempo ni las columnas de
     * EXCLUDED_COLUMNS; luego el modelo ajusta la copia (código nuevo, sufijo "-COPIA",
     * estado Inactivo, etc.) y se guarda. La autorización (Gate "duplicate") la hace quien
     * llama (trait DuplicatesRows), no esta clase.
     *
     * @template TModel of Model&Duplicable
     *
     * @param  TModel  $source  Registro original; no se modifica.
     * @return TModel Copia ya guardada, del mismo tipo que el original.
     */
    public function execute(Model&Duplicable $source, User $actor): Model
    {
        $copy = $source->replicate(self::EXCLUDED_COLUMNS);
        $copy->prepareDuplicate($actor);
        $copy->save();

        return $copy;
    }
}

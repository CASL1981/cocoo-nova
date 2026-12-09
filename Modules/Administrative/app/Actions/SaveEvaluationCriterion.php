<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Punto único de escritura de los criterios de evaluación de proveedores (FO-400-37): pantalla, importación y
 * carga inicial. La descripción es única sin distinguir mayúsculas (incluye eliminados); el seguimiento debe ser
 * una opción de la característica provider_follow_up_method (o el texto que ya tenía).
 */
final class SaveEvaluationCriterion
{
    /**
     * Crea o actualiza un criterio. Un criterio nuevo nace Activo.
     *
     * @param  array<string, mixed>  $data  atributos del formulario o de la fila importada
     * @param  ?EvaluationCriterion  $criterion  criterio a editar; null = crear uno nuevo
     * @return EvaluationCriterion el criterio guardado
     *
     * @throws ValidationException si la descripción ya existe o el seguimiento no es una opción válida
     */
    public function execute(array $data, ?EvaluationCriterion $criterion = null): EvaluationCriterion
    {
        if (array_key_exists('description', $data)) {
            // Se quitan los espacios de los extremos y se dejan espacios simples antes de comparar y guardar.
            $data['description'] = (string) preg_replace('/\s+/u', ' ', trim((string) $data['description']));
            $this->ensureUniqueDescription($data['description'], $criterion);
        }

        // followUpOptions() trae las opciones activas de la característica más el texto que el criterio ya tenía, para
        // no rechazar al editar un criterio cuyo seguimiento se inactivó después.
        if (array_key_exists('follow_up', $data) && ! isset(EvaluationCriterion::followUpOptions($criterion?->follow_up)[(string) $data['follow_up']])) {
            throw ValidationException::withMessages(['follow_up' => 'Elige un seguimiento de la lista (se administra en Características).']);
        }

        $criterion ??= new EvaluationCriterion(['status' => Status::Active]);
        $criterion->fill($data)->save();

        return $criterion;
    }

    /**
     * Valida que no exista otro criterio con la misma descripción, sin distinguir mayúsculas e incluidos los
     * eliminados (al editar se excluye el propio criterio).
     *
     * @throws ValidationException si la descripción ya está en uso
     */
    private function ensureUniqueDescription(string $description, ?EvaluationCriterion $criterion): void
    {
        $exists = EvaluationCriterion::withTrashed()
            ->whereRaw('LOWER(description) = ?', [mb_strtolower($description)])
            ->when($criterion, fn ($query) => $query->whereKeyNot($criterion?->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['description' => 'Ya existe un criterio con esta descripción (puede estar eliminado).']);
        }
    }
}

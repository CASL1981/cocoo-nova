<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use App\Enums\Status;
use Illuminate\Validation\ValidationException;
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * Punto único de escritura de los criterios de reevaluación (FO-400-38). El nombre es único sin distinguir
 * mayúsculas (incluidos eliminados) y las escalas van de menor a mayor (bajo < medio < alto). La suma de pesos no se
 * valida aquí (se reparte entre varios criterios): la exige ReevaluationWorkflow al crear una reevaluación.
 */
final class SaveReevaluationCriterion
{
    /**
     * Crea o actualiza un criterio de reevaluación. Un criterio nuevo nace Activo.
     *
     * Los campos que no lleguen en `$data` se toman del criterio actual (útil en importaciones parciales).
     *
     * @param  array<string, mixed>  $data  name, low_value, mid_value, high_value, intermediate_labels, peso y demás
     * @param  ?ReevaluationCriterion  $criterion  criterio a editar; null = crear uno nuevo
     * @return ReevaluationCriterion el criterio guardado
     *
     * @throws ValidationException si el nombre ya existe o las escalas no van de menor a mayor
     */
    public function execute(array $data, ?ReevaluationCriterion $criterion = null): ReevaluationCriterion
    {
        // Nombre sin espacios en los extremos y con espacios simples; si no llega, se conserva el actual.
        $data['name'] = (string) preg_replace('/\s+/u', ' ', trim((string) ($data['name'] ?? $criterion?->name)));

        $exists = ReevaluationCriterion::withTrashed()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])
            ->when($criterion, fn ($query) => $query->whereKeyNot($criterion?->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Ya existe un criterio con este nombre (puede estar eliminado).']);
        }

        // Escalas baja, media y alta (en el formato 1, 4 y 5); si no llegan se toman las del criterio actual.
        $low = (int) ($data['low_value'] ?? $criterion?->low_value);
        $mid = (int) ($data['mid_value'] ?? $criterion?->mid_value);
        $high = (int) ($data['high_value'] ?? $criterion?->high_value);

        if (! ($low < $mid && $mid < $high)) {
            throw ValidationException::withMessages(['mid_value' => 'Las escalas van de menor a mayor: bajo < medio < alto.']);
        }

        // Las descripciones intermedias solo aplican a las escalas entre la baja y la alta (sin la media): al cambiar
        // las escalas se descartan las que quedan por fuera.
        $data['intermediate_labels'] = ReevaluationCriterion::normalizeIntermediateLabels(
            array_key_exists('intermediate_labels', $data) ? (array) $data['intermediate_labels'] : $criterion?->intermediate_labels,
            $low, $mid, $high,
        );

        $criterion ??= new ReevaluationCriterion(['status' => Status::Active]);
        $criterion->fill($data)->save();

        return $criterion;
    }
}

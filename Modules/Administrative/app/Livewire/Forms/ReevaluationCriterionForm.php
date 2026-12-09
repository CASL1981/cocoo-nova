<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Livewire\Form;
use Modules\Administrative\App\Models\ReevaluationCriterion;

/**
 * Formulario de un criterio de reevaluación (FO-400-38): nombre, qué evalúa, peso y los tres parámetros con su escala.
 */
final class ReevaluationCriterionForm extends Form
{
    use SanitizesPayload;

    // Criterio en edición; null al crear uno nuevo.
    public ?ReevaluationCriterion $criterion = null;

    // Posición en el formato; al crear, el modal propone el siguiente al último usado.
    public int|string|null $sort_order = null;

    public string $name = '';

    public ?string $description = null;

    // Peso (1 a 100) del criterio; los criterios activos deben sumar 100 para poder reevaluar.
    public int|string|null $weight = null;

    // Los tres parámetros del formato con su escala. Valores por defecto 1 / 4 / 5: la escala del
    // FO-400-38 v4 (bajo = 1, medio = 4, alto = 5). La calificación usa la escala alta como máximo:
    // Σ(escala obtenida × peso) / Σ(peso × escala alta) × 100.
    public string $low_label = '';

    public int|string $low_value = 1;

    public string $mid_label = '';

    public int|string $mid_value = 4;

    public string $high_label = '';

    public int|string $high_value = 5;

    /** @var array<int|string, string|null> Descripciones opcionales de las escalas intermedias: escala => texto. */
    public array $intermediate_labels = [];

    /**
     * Carga el criterio a editar; sin descripciones intermedias guardadas (null) queda un arreglo vacío.
     */
    public function setCriterion(ReevaluationCriterion $criterion): void
    {
        $this->criterion = $criterion;
        $this->fill($criterion->only(['sort_order', 'name', 'description', 'weight', 'low_label', 'low_value', 'mid_label', 'mid_value', 'high_label', 'high_value']));
        $this->intermediate_labels = $criterion->intermediate_labels ?? [];
    }

    /**
     * Escalas intermedias que se muestran en el formulario según las escalas escritas (ej. 2 y 3 con 1, 4 y 5).
     * Devuelve vacío mientras alguna escala no sea numérica (el usuario está escribiendo) o si no
     * cumplen bajo < medio < alto, para no mostrar campos sin sentido.
     *
     * @return list<int>
     */
    public function intermediateScales(): array
    {
        foreach ([$this->low_value, $this->mid_value, $this->high_value] as $value) {
            if (! is_numeric($value)) {
                return [];
            }
        }

        $low = (int) $this->low_value;
        $mid = (int) $this->mid_value;
        $high = (int) $this->high_value;

        return $low < $mid && $mid < $high ? ReevaluationCriterion::intermediateScales($low, $mid, $high) : [];
    }

    /**
     * Reglas: orden 1-999, peso 1-100, escalas entre 0 y 10 (la alta mínimo 1, porque es el
     * divisor de la calificación). El orden bajo < medio < alto lo valida SaveReevaluationCriterion.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'weight' => ['required', 'integer', 'min:1', 'max:100'],
            'low_label' => ['required', 'string', 'max:150'],
            'low_value' => ['required', 'integer', 'min:0', 'max:10'],
            'mid_label' => ['required', 'string', 'max:150'],
            'mid_value' => ['required', 'integer', 'min:0', 'max:10'],
            'high_label' => ['required', 'string', 'max:150'],
            'high_value' => ['required', 'integer', 'min:1', 'max:10'],
            'intermediate_labels' => ['array'],
            'intermediate_labels.*' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'sort_order' => 'orden', 'name' => 'nombre', 'description' => 'qué evalúa', 'weight' => 'peso',
            'low_label' => 'parámetro bajo', 'low_value' => 'escala baja', 'mid_label' => 'parámetro medio', 'mid_value' => 'escala media',
            'high_label' => 'parámetro alto', 'high_value' => 'escala alta', 'intermediate_labels.*' => 'parámetro intermedio',
        ];
    }

    /**
     * Datos validados y saneados, con orden, peso y escalas convertidos a entero.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        foreach (['sort_order', 'weight', 'low_value', 'mid_value', 'high_value'] as $field) {
            $data[$field] = (int) $data[$field];
        }

        return $data;
    }
}

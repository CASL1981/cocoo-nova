<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Enums\SupplyType;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Formulario de un criterio de evaluación de proveedores (FO-400-37). El estado se gestiona con activar/inactivar.
 */
final class EvaluationCriterionForm extends Form
{
    use SanitizesPayload;

    // Criterio en edición; null al crear uno nuevo.
    public ?EvaluationCriterion $criterion = null;

    // Tipo de proveedor (enum SupplyType: Bien/Servicio). Por defecto "Servicio", el caso más
    // frecuente en los criterios del formato.
    public string $supply_type = 'service';

    public string $description = '';

    // Impacto (enum ProviderImpact): vacío obliga a elegirlo de forma consciente.
    public string $impact = '';

    // Texto de la opción de la característica `provider_follow_up_method`.
    public string $follow_up = '';

    /**
     * Carga en el formulario el criterio a editar (los enums se pasan a su valor).
     */
    public function setCriterion(EvaluationCriterion $criterion): void
    {
        $this->criterion = $criterion;
        $this->fill([
            'supply_type' => $criterion->supply_type->value,
            'description' => $criterion->description,
            'impact' => $criterion->impact->value,
            'follow_up' => $criterion->follow_up,
        ]);
    }

    /**
     * Reglas: tipo e impacto deben ser casos de sus enums; el seguimiento debe ser una opción
     * vigente de la característica (o la ya guardada). La unicidad de la descripción no se valida
     * aquí sino en SaveEvaluationCriterion (sin distinguir mayúsculas e incluidos eliminados).
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'supply_type' => ['required', Rule::enum(SupplyType::class)],
            'description' => ['required', 'string', 'min:3', 'max:255'],
            'impact' => ['required', Rule::enum(ProviderImpact::class)],
            'follow_up' => ['required', 'string', Rule::in(array_keys(EvaluationCriterion::followUpOptions($this->criterion?->follow_up)))],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['follow_up.in' => 'Elige un seguimiento de la lista (se administra en Características).'];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['supply_type' => 'tipo de proveedor', 'description' => 'descripción del bien o servicio', 'impact' => 'impacto', 'follow_up' => 'seguimiento y control'];
    }

    /**
     * Datos validados y saneados listos para SaveEvaluationCriterion.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

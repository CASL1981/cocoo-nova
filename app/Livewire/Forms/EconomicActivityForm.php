<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use App\Models\EconomicActivity;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Formulario de creación y edición de una actividad económica CIIU.
 * El estado no se edita aquí: se gestiona con la acción de activar/inactivar.
 */
final class EconomicActivityForm extends Form
{
    use SanitizesPayload;

    // Actividad en edición; null cuando se crea una nueva.
    public ?EconomicActivity $activity = null;

    public string $code = '';

    public string $description = '';

    // El código es de solo lectura cuando la actividad ya está en uso en proveedores.
    // Solo es visual: la regla real la aplica SaveEconomicActivity con isInUse().
    public bool $codeLocked = false;

    /** Carga la actividad para editar y calcula si su código queda bloqueado. */
    public function setActivity(EconomicActivity $activity): void
    {
        $this->activity = $activity;
        $this->codeLocked = $activity->isInUse();
        $this->code = $activity->code;
        $this->description = $activity->description;
    }

    /**
     * Código: exactamente 4 dígitos (CODE_REGEX, ej. 4645 o 0010) y único incluidas eliminadas.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.EconomicActivity::CODE_REGEX, Rule::unique(EconomicActivity::class, 'code')->ignore($this->activity)],
            'description' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'code.regex' => 'El código CIIU tiene exactamente cuatro dígitos (ej. 4645 o 0010).',
            'code.unique' => 'Ya existe una actividad con este código (puede estar eliminada).',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['code' => 'código', 'description' => 'descripción'];
    }

    /**
     * Datos validados y limpios listos para persistir. Quita espacios del código antes de
     * validar (ej. ' 4645 ' → '4645'); la descripción se valida tal cual.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $this->code = trim($this->code);

        return $this->sanitize($this->validate());
    }
}

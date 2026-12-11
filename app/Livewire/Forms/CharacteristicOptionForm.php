<?php

namespace App\Livewire\Forms;

use App\Enums\Status;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\CharacteristicOption;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

/**
 * Formulario de una opción de Característica general (CharacteristicOptionFormModal).
 * Por defecto nace Activa. El nombre es único dentro de su característica (incluidas las eliminadas).
 */
class CharacteristicOptionForm extends Form
{
    use SanitizesPayload;

    // Opción en edición; null al crear.
    public ?CharacteristicOption $option = null;

    // Característica de la opción: la fija el servidor (openCreate/setOption) y el navegador no puede cambiarla
    // (#[Locked]). Además se valida que exista y no esté eliminada (2026-12-10).
    #[Locked]
    public ?int $characteristicId = null;

    public string $name = '';

    public string $status = 'active';

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        return [
            'characteristicId' => ['required', 'integer', Rule::exists('characteristics', 'id')->whereNull('deleted_at')],
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('characteristic_options', 'name')
                    ->where(fn ($q) => $q->where('characteristic_id', $this->characteristicId))
                    ->ignore($this->option),
            ],
            'status' => ['required', Rule::enum(Status::class)],
        ];
    }

    /** Carga la opción para editar, con su característica padre. */
    public function setOption(CharacteristicOption $option): void
    {
        $this->option = $option;
        $this->characteristicId = $option->characteristic_id;
        $this->name = $option->name;
        $this->status = $option->status->value;
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['characteristicId' => 'característica'];
    }

    /**
     * Datos validados (name, status) más characteristic_id para SaveCharacteristicOption.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        return ['name' => $data['name'], 'status' => $data['status'], 'characteristic_id' => (int) $data['characteristicId']];
    }
}

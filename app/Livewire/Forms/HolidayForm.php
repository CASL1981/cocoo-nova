<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use App\Models\Holiday;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Formulario de creación y edición de un festivo.
 */
final class HolidayForm extends Form
{
    use SanitizesPayload;

    // Festivo en edición; null cuando se crea uno nuevo.
    public ?Holiday $holiday = null;

    // Fecha en formato Y-m-d (ej. 2026-12-08), como la entrega el campo de fecha.
    public string $date = '';

    public string $name = '';

    /** Carga el festivo para editar. */
    public function setHoliday(Holiday $holiday): void
    {
        $this->holiday = $holiday;
        $this->date = $holiday->date->toDateString();
        $this->name = $holiday->name;
    }

    /**
     * Una sola fecha por festivo, contando los eliminados (para recuperarlo se restaura).
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', Rule::unique(Holiday::class, 'date')->ignore($this->holiday)],
            'name' => ['required', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['date.unique' => 'Ya existe un festivo en esta fecha (si está eliminado, restáuralo).'];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['date' => 'fecha', 'name' => 'nombre'];
    }

    /**
     * Datos validados y limpios listos para persistir.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

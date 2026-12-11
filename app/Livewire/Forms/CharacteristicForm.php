<?php

namespace App\Livewire\Forms;

use App\Enums\Status;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\Characteristic;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Formulario de una Característica general (CharacteristicFormModal).
 * Por defecto nace Activa; el código identifica la característica en el código fuente
 * (ej. vat_rates, supply_article_unit), por eso solo admite minúsculas, números y guion bajo.
 */
class CharacteristicForm extends Form
{
    use SanitizesPayload;

    // Característica en edición; null al crear.
    public ?Characteristic $characteristic = null;

    public string $name = '';

    public string $code = '';

    public string $status = 'active';

    // El código ya está en uso (la característica tiene opciones): se muestra de solo lectura.
    // No es #[Locked]: SaveCharacteristic vuelve a verificarlo con isCodeLocked().
    public bool $codeLocked = false;

    /**
     * Código: obligatorio, máx. 100, patrón ^[a-z0-9_]+$ y único (incluidas eliminadas).
     * Con el código bloqueado, además solo acepta el código actual (Rule::in).
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $code = ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/', Rule::unique('characteristics', 'code')->ignore($this->characteristic)];

        if ($this->codeLocked && $this->characteristic !== null) {
            $code[] = Rule::in([$this->characteristic->code]);
        }

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => $code,
            'status' => ['required', Rule::enum(Status::class)],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return ['code.in' => 'El código no se puede cambiar: la característica ya tiene opciones en uso.'];
    }

    /** Carga la característica para editar y calcula si su código queda bloqueado. */
    public function setCharacteristic(Characteristic $characteristic): void
    {
        $this->characteristic = $characteristic;
        $this->codeLocked = $characteristic->isCodeLocked();
        $this->name = $characteristic->name;
        $this->code = $characteristic->code;
        $this->status = $characteristic->status->value;
    }

    /**
     * Datos validados (name, code, status) con vacíos convertidos en null.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

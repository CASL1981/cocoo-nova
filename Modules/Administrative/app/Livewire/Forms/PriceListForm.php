<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Livewire\Forms;

use App\Livewire\Concerns\SanitizesPayload;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\Administrative\App\Models\PriceList;

/**
 * Formulario del encabezado de una lista de precios. El cruce de vigencias lo valida SavePriceList.
 */
final class PriceListForm extends Form
{
    use SanitizesPayload;

    // Lista en edición; null cuando se crea una nueva.
    public ?PriceList $list = null;

    public int|string|null $provider_id = null;

    public string $name = '';

    // Inicio de la vigencia (Y-m-d).
    public string $valid_from = '';

    // Fin de la vigencia; null = lista sin fecha de terminación.
    public ?string $valid_to = null;

    /**
     * Carga el encabezado de la lista a editar (fechas en formato Y-m-d).
     */
    public function setList(PriceList $list): void
    {
        $this->list = $list;
        $this->provider_id = $list->provider_id;
        $this->name = $list->name;
        $this->valid_from = $list->valid_from->toDateString();
        $this->valid_to = $list->valid_to?->toDateString();
    }

    /**
     * Reglas: proveedor con vinculación administrativa activa (o el ya guardado) y fin de vigencia
     * igual o posterior al inicio. Que dos listas activas del mismo proveedor no se crucen lo
     * valida SavePriceList.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'provider_id' => ['required', 'integer', Rule::in(array_keys(PriceList::providerOptions($this->list?->provider_id)))],
            'name' => ['required', 'string', 'max:100'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'provider_id.in' => 'Elige un proveedor con vinculación administrativa activa.',
            'valid_to.after_or_equal' => 'La vigencia debe terminar en la fecha de inicio o después.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['provider_id' => 'proveedor', 'name' => 'nombre', 'valid_from' => 'vigente desde', 'valid_to' => 'vigente hasta'];
    }

    /**
     * Datos validados; el nombre en mayúscula.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        $data['provider_id'] = (int) $data['provider_id'];
        $data['name'] = mb_strtoupper(trim((string) $data['name']));

        return $data;
    }
}

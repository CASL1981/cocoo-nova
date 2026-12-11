<?php

namespace App\Livewire\Forms;

use App\Enums\ServicePointStatus;
use App\Enums\ServicePointType;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\ServicePoint;
use Illuminate\Validation\Rule;
use Livewire\Form;

/**
 * Datos y validación del formulario de ServicePoint (modal de crear/editar).
 */
class ServicePointForm extends Form
{
    use SanitizesPayload;

    // Sede en edición; null al crear.
    public ?ServicePoint $servicePoint = null;

    // Código del C.C. (ej. '1' = Oficina Principal, ServicePoint::HEADQUARTERS_CODE); único.
    public string $code = '';

    public string $name = '';

    // Nombre corto: encabezado de columna en reportes (consolidado de pendientes).
    public string $abbreviation = '';

    // Tipo de sede (ServicePointType); por defecto 'other'. Headquarters agrupa las órdenes
    // de compra de Oficina Principal; las demás van con Farmacias.
    public string $type = 'other';

    public string $address = '';

    public string $phone = '';

    // Mínimo y máximo: enteros opcionales (texto en el formulario); el máximo no puede ser menor
    // que el mínimo (ej. mínimo 10 y máximo 5 se rechaza).
    public string $minimum = '';

    public string $maximum = '';

    public string $status = 'active';

    /**
     * Código y abreviatura únicos (incluidas eliminadas); la abreviatura encabeza las columnas
     * del consolidado de pendientes, por eso es obligatoria.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('service_points', 'code')->ignore($this->servicePoint)],
            'name' => ['required', 'string', 'max:150'],
            'abbreviation' => ['required', 'string', 'max:20', Rule::unique('service_points', 'abbreviation')->ignore($this->servicePoint)],
            'type' => ['required', Rule::enum(ServicePointType::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'minimum' => ['nullable', 'integer', 'min:0'],
            'maximum' => ['nullable', 'integer', 'min:0', 'gte:minimum'],
            'status' => ['required', Rule::enum(ServicePointStatus::class)],
        ];
    }

    /** Carga la sede para editar; los nulos pasan a '' y los números a texto para los campos. */
    public function setServicePoint(ServicePoint $servicePoint): void
    {
        $this->servicePoint = $servicePoint;
        $this->code = $servicePoint->code;
        $this->name = $servicePoint->name;
        $this->abbreviation = $servicePoint->abbreviation;
        $this->type = $servicePoint->type->value;
        $this->address = (string) ($servicePoint->address ?? '');
        $this->phone = (string) ($servicePoint->phone ?? '');
        $this->minimum = (string) ($servicePoint->minimum ?? '');
        $this->maximum = (string) ($servicePoint->maximum ?? '');
        $this->status = $servicePoint->status->value;
    }

    /**
     * Datos validados; los campos vacíos (dirección, teléfono, mínimo, máximo) salen como null.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->sanitize($this->validate());
    }
}

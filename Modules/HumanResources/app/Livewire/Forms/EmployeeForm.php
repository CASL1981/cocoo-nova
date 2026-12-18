<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Livewire\Forms;

use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\GeographicLocation;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Enums\BloodType;
use Modules\HumanResources\App\Enums\Gender;
use Modules\HumanResources\App\Enums\MilitaryCardClass;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Formulario del empleado (Talento Humano → Empleados). En pantalla los datos personales son obligatorios aunque en
 * la base sean opcionales (el histórico del sistema anterior llegó incompleto y se completa al editar).
 *
 * Los departamentos (expedition/residence/birth_department_id) solo alimentan los selects dependientes de ciudad:
 * no se guardan (el departamento es el padre de la ciudad).
 */
final class EmployeeForm extends Form
{
    use SanitizesPayload;

    /** Lugares del empleado: prefijo del campo => si la ciudad es obligatoria. */
    public const PLACES = ['expedition' => false, 'residence' => true, 'birth' => false];

    public ?Employee $employee = null;

    public string $document_type = 'CC';

    public string $identification = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $email = '';

    // Correo institucional (opcional): si existe es el correo de ingreso del usuario del sistema.
    public string $institutional_email = '';

    public string $expedition_department_id = '';

    public string $expedition_municipality_id = '';

    public string $housing_type = '';

    public string $address = '';

    public string $neighborhood = '';

    public string $stratum = '';

    public string $mobile_phone = '';

    public string $emergency_phone = '';

    public string $residence_department_id = '';

    public string $residence_municipality_id = '';

    public string $gender = '';

    public string $birth_date = '';

    public string $birth_department_id = '';

    public string $birth_municipality_id = '';

    public string $blood_type = '';

    public string $marital_status = '';

    public string $children_count = '0';

    public string $military_card_number = '';

    public string $military_card_class = '';

    public string $military_district = '';

    public string $position_id = '';

    public string $service_point_id = '';

    /** Carga el empleado a editar: enums e ids pasan a texto y cada ciudad trae su departamento. */
    public function setEmployee(Employee $employee): void
    {
        $this->employee = $employee;

        foreach (['identification', 'first_name', 'last_name', 'email', 'institutional_email', 'housing_type', 'address', 'neighborhood', 'stratum',
            'mobile_phone', 'emergency_phone', 'marital_status', 'children_count', 'military_card_number', 'military_district',
            'position_id', 'service_point_id'] as $field) {
            $this->{$field} = (string) ($employee->{$field} ?? '');
        }

        $this->document_type = $employee->document_type->value;
        $this->gender = (string) $employee->gender?->value;
        $this->blood_type = (string) $employee->blood_type?->value;
        $this->military_card_class = (string) $employee->military_card_class?->value;
        $this->birth_date = (string) $employee->birth_date?->format('Y-m-d');

        foreach (array_keys(self::PLACES) as $place) {
            $cityId = $employee->{"{$place}_municipality_id"};
            $this->{"{$place}_municipality_id"} = (string) ($cityId ?? '');
            $this->{"{$place}_department_id"} = (string) ($cityId === null ? '' : GeographicLocation::query()->whereKey($cityId)->value('parent_id'));
        }
    }

    /** @return array<string, array<int, mixed>> */
    protected function rules(): array
    {
        $rules = [
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forPeople()))],
            // Cédulas y tarjetas: solo dígitos (6 a 10); pasaporte y cédula de extranjería: alfanumérico hasta 15.
            'identification' => ['required', 'string', in_array($this->document_type, ['PAS', 'CE'], true) ? 'regex:/^[A-Za-z0-9]{4,15}$/' : 'regex:/^\d{6,10}$/'],
            'first_name' => ['required', 'string', 'min:2', 'max:100'],
            'last_name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'institutional_email' => ['nullable', 'email:rfc', 'max:150'],
            'housing_type' => ['required', 'string', Rule::in(array_keys(HrCharacteristicOption::namesFor(Employee::HOUSING_TYPE_CODE, $this->employee?->housing_type)))],
            'address' => ['required', 'string', 'max:250'],
            'neighborhood' => ['nullable', 'string', 'max:100'],
            'stratum' => ['required', 'integer', 'between:1,6'],
            'mobile_phone' => ['required', 'regex:/^[0-9 +()-]{7,20}$/'],
            'emergency_phone' => ['required', 'regex:/^[0-9 +()-]{7,20}$/'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'birth_date' => ['required', 'date', 'before_or_equal:'.now()->subYears(14)->format('Y-m-d'), 'after:1920-01-01'],
            'blood_type' => ['required', Rule::enum(BloodType::class)],
            'marital_status' => ['required', 'string', Rule::in(array_keys(HrCharacteristicOption::namesFor(Employee::MARITAL_STATUS_CODE, $this->employee?->marital_status)))],
            'children_count' => ['required', 'integer', 'between:0,20'],
            'military_card_number' => ['nullable', 'string', 'max:30'],
            'military_card_class' => ['nullable', 'required_with:military_card_number', Rule::enum(MilitaryCardClass::class)],
            'military_district' => ['nullable', 'string', 'max:50'],
            'position_id' => ['required', 'integer'],
            'service_point_id' => ['required', 'integer', Rule::exists('service_points', 'id')->whereNull('deleted_at')],
        ];

        foreach (self::PLACES as $place => $required) {
            $rules["{$place}_department_id"] = [$required ? 'required' : 'nullable', GeographicLocation::existsRule(GeographicLevel::Department)];
            $rules["{$place}_municipality_id"] = [$required ? 'required' : "required_with:{$place}_department_id", 'nullable',
                GeographicLocation::existsRule(GeographicLevel::City, $this->{"{$place}_department_id"}, withParent: true)];
        }

        return $rules;
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'identification.regex' => 'La identificación debe tener de 6 a 10 dígitos (pasaporte o cédula de extranjería: letras y números).',
            'birth_date.before_or_equal' => 'El empleado debe tener al menos 14 años.',
            'housing_type.in' => 'Elige un tipo de vivienda de la lista (se administra en Talento Humano → Características).',
            'marital_status.in' => 'Elige un estado civil de la lista (se administra en Talento Humano → Características).',
            'military_card_class.required_with' => 'Indica la clase de la libreta militar.',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'document_type' => 'tipo de documento', 'identification' => 'identificación', 'first_name' => 'nombres', 'last_name' => 'apellidos',
            'email' => 'correo personal', 'institutional_email' => 'correo institucional', 'housing_type' => 'tipo de vivienda', 'address' => 'dirección', 'neighborhood' => 'barrio', 'stratum' => 'estrato',
            'mobile_phone' => 'celular', 'emergency_phone' => 'teléfono de emergencia', 'gender' => 'sexo', 'birth_date' => 'fecha de nacimiento',
            'blood_type' => 'grupo sanguíneo', 'marital_status' => 'estado civil', 'children_count' => 'número de hijos',
            'military_card_number' => 'número de libreta militar', 'military_card_class' => 'clase de libreta', 'military_district' => 'distrito militar',
            'position_id' => 'cargo', 'service_point_id' => 'sede',
            'expedition_department_id' => 'departamento de expedición', 'expedition_municipality_id' => 'ciudad de expedición',
            'residence_department_id' => 'departamento de residencia', 'residence_municipality_id' => 'ciudad de residencia',
            'birth_department_id' => 'departamento de nacimiento', 'birth_municipality_id' => 'ciudad de nacimiento',
        ];
    }

    /**
     * Datos validados y saneados para SaveEmployee, sin los departamentos (solo filtran las ciudades).
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());

        foreach (array_keys(self::PLACES) as $place) {
            unset($data["{$place}_department_id"]);
        }

        return $data;
    }
}

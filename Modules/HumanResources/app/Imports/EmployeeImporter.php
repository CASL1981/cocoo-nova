<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Imports;

use App\Contracts\RowImporter;
use App\Enums\GeographicLevel;
use App\Enums\IdentityDocumentType;
use App\Enums\Status;
use App\Models\GeographicLocation;
use App\Models\ServicePoint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\HumanResources\App\Actions\SaveEmployee;
use Modules\HumanResources\App\Enums\BloodType;
use Modules\HumanResources\App\Enums\Gender;
use Modules\HumanResources\App\Enums\MilitaryCardClass;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Importación de empleados. La comparten la pantalla (Talento Humano → Empleados) y EmployeeSeeder (hoja
 * hr_employees de DB.xlsx, generada desde el sistema anterior con doc/hr-empleados-depurado.xlsx).
 *
 * Clave: identificación (existente, aunque esté eliminado, se actualiza). Formatos aceptados:
 * - Lugares: "código DANE - CIUDAD" (ej. "23660 - SAHAGÚN") o solo el código.
 * - Cargo: nombre del cargo de Talento Humano → Cargos (sin distinguir mayúsculas). Sede: código de la sede.
 * - Sexo, grupo sanguíneo, clase de libreta y estado: valor o etiqueta (F/Femenino, Primera/Primera clase, Activo).
 * - Vivienda y estado civil: texto de la opción de la característica (sin distinguir mayúsculas).
 * Solo identidad, correo, cargo y sede son obligatorios: el histórico llega incompleto y se completa en pantalla.
 */
final class EmployeeImporter implements RowImporter
{
    public function __construct(private readonly SaveEmployee $save = new SaveEmployee) {}

    public function modelClass(): string
    {
        return Employee::class;
    }

    public function columns(): array
    {
        return [
            'document_type' => 'Tipo de documento (CC, CE, TI, PAS, RC)',
            'identification' => 'Identificación',
            'first_name' => 'Nombres',
            'last_name' => 'Apellidos',
            'email' => 'Correo personal',
            'institutional_email' => 'Correo institucional (opcional; es el de ingreso)',
            'expedition_municipality' => 'Ciudad de expedición (código DANE - ciudad)',
            'housing_type' => 'Tipo de vivienda',
            'address' => 'Dirección',
            'neighborhood' => 'Barrio',
            'stratum' => 'Estrato',
            'mobile_phone' => 'Celular',
            'emergency_phone' => 'Teléfono de emergencia',
            'residence_municipality' => 'Ciudad de residencia (código DANE - ciudad)',
            'gender' => 'Sexo (F/M/O)',
            'birth_date' => 'Fecha de nacimiento',
            'birth_municipality' => 'Ciudad de nacimiento (código DANE - ciudad)',
            'blood_type' => 'Grupo sanguíneo',
            'marital_status' => 'Estado civil',
            'children_count' => 'Número de hijos',
            'military_card_number' => 'Número de libreta militar',
            'military_card_class' => 'Clase de libreta (Primera/Segunda)',
            'military_district' => 'Distrito militar',
            'position' => 'Cargo',
            'service_point' => 'Sede (código)',
            'status' => 'Estado',
        ];
    }

    public function key(): string
    {
        return 'identification';
    }

    public function rules(): array
    {
        $city = GeographicLocation::existsRule(GeographicLevel::City);

        return [
            'document_type' => ['required', Rule::in(array_map(fn (IdentityDocumentType $type) => $type->value, IdentityDocumentType::forPeople()))],
            'identification' => ['required', 'string', 'regex:/^[A-Za-z0-9]{4,15}$/'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'institutional_email' => ['nullable', 'email', 'max:150'],
            'expedition_municipality' => ['nullable', $city],
            'housing_type' => ['nullable', Rule::in(array_keys(HrCharacteristicOption::namesFor(Employee::HOUSING_TYPE_CODE)))],
            'address' => ['nullable', 'string', 'max:250'],
            'neighborhood' => ['nullable', 'string', 'max:100'],
            'stratum' => ['nullable', 'integer', 'between:1,6'],
            'mobile_phone' => ['nullable', 'string', 'max:20'],
            'emergency_phone' => ['nullable', 'string', 'max:20'],
            'residence_municipality' => ['nullable', $city],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'birth_date' => ['nullable', 'date'],
            'birth_municipality' => ['nullable', $city],
            'blood_type' => ['nullable', Rule::enum(BloodType::class)],
            'marital_status' => ['nullable', Rule::in(array_keys(HrCharacteristicOption::namesFor(Employee::MARITAL_STATUS_CODE)))],
            'children_count' => ['nullable', 'integer', 'between:0,20'],
            'military_card_number' => ['nullable', 'string', 'max:30'],
            'military_card_class' => ['nullable', Rule::enum(MilitaryCardClass::class)],
            'military_district' => ['nullable', 'string', 'max:50'],
            'position' => ['required', Rule::exists(HrCharacteristicOption::class, 'id')->whereNull('deleted_at')
                ->whereIn('hr_characteristic_id', HrCharacteristic::query()->where('code', HrCharacteristic::POSITIONS_CODE)->pluck('id')->all())],
            'service_point' => ['required', Rule::exists(ServicePoint::class, 'id')->whereNull('deleted_at')],
            'status' => ['nullable', Rule::enum(Status::class)],
        ];
    }

    /** Traduce textos y códigos de la fila a los valores que guarda SaveEmployee. */
    public function prepare(array $row): array
    {
        $row = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $row);

        // Correos copiados de otros sistemas: sin caracteres invisibles (espacio de ancho cero) y, si traen varios
        // separados por espacios o saltos de línea, el primero.
        foreach (['email', 'institutional_email'] as $field) {
            if (is_string($row[$field] ?? null)) {
                $clean = trim((string) preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00A0}]/u', ' ', $row[$field]));
                $row[$field] = (string) (preg_split('/\s+/u', $clean)[0] ?? '');
            }
        }

        // Las claves se conservan (ImportRows valida por columna); los valores pasan a ids. save() las renombra.
        foreach (['expedition', 'residence', 'birth'] as $place) {
            if (array_key_exists("{$place}_municipality", $row)) {
                $row["{$place}_municipality"] = $this->cityId($row["{$place}_municipality"]);
            }
        }

        if (array_key_exists('position', $row)) {
            $row['position'] = $this->positionId($row['position']);
        }

        if (array_key_exists('service_point', $row)) {
            $code = trim((string) $row['service_point']);
            $row['service_point'] = $code === '' ? null : (int) (ServicePoint::query()->where('code', $code)->value('id') ?? 0);
        }

        // La hoja del sistema anterior escribe "Primera"/"Segunda" (sin "clase"): se aceptan además de las etiquetas.
        if (is_string($row['military_card_class'] ?? null)) {
            $class = mb_strtolower(trim($row['military_card_class']));
            $row['military_card_class'] = match (true) {
                str_starts_with($class, 'primera') => MilitaryCardClass::First->value,
                str_starts_with($class, 'segunda') => MilitaryCardClass::Second->value,
                default => $row['military_card_class'],
            };
        }

        foreach (['gender' => Gender::options(), 'blood_type' => BloodType::options(), 'status' => Status::options(),
            'military_card_class' => MilitaryCardClass::options()] as $field => $options) {
            if (is_string($row[$field] ?? null)) {
                $row[$field] = $this->byLabel($row[$field], $options);
            }
        }

        foreach (['housing_type' => Employee::HOUSING_TYPE_CODE, 'marital_status' => Employee::MARITAL_STATUS_CODE] as $field => $code) {
            if (is_string($row[$field] ?? null)) {
                $row[$field] = $this->byLabel($row[$field], HrCharacteristicOption::namesFor($code), lowercase: false);
            }
        }

        if (isset($row['document_type'])) {
            $row['document_type'] = mb_strtoupper((string) $row['document_type']);
        }

        if (is_numeric($row['birth_date'] ?? null)) {
            $row['birth_date'] = ExcelDate::excelToDateTimeObject((float) $row['birth_date'])->format('Y-m-d');
        }

        foreach (['identification', 'mobile_phone', 'emergency_phone', 'military_card_number', 'military_district', 'stratum', 'children_count'] as $field) {
            if (is_float($row[$field] ?? null) || is_int($row[$field] ?? null)) {
                $row[$field] = (string) (int) $row[$field];
            }
        }

        return array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $row);
    }

    /** Columna del archivo => campo del empleado, para las columnas que no se llaman igual. */
    private const FIELD_NAMES = [
        'expedition_municipality' => 'expedition_municipality_id', 'residence_municipality' => 'residence_municipality_id',
        'birth_municipality' => 'birth_municipality_id', 'position' => 'position_id', 'service_point' => 'service_point_id',
    ];

    /** Guarda con SaveEmployee; un estado vacío no se envía para no pisar el actual. */
    public function save(array $data, ?Model $existing): void
    {
        foreach (self::FIELD_NAMES as $column => $field) {
            if (array_key_exists($column, $data)) {
                $data[$field] = $data[$column];
                unset($data[$column]);
            }
        }

        if (array_key_exists('status', $data) && $data['status'] === null) {
            unset($data['status']);
        }

        $this->save->execute($data, $existing instanceof Employee ? $existing : null);
    }

    /** Id de la ciudad a partir de "23660 - SAHAGÚN" o "23660"; null si está vacía; 0 si el código no existe (falla la regla). */
    private function cityId(mixed $value): ?int
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        $code = trim(explode(' - ', $text)[0]);
        $code = ctype_digit($code) ? str_pad($code, 5, '0', STR_PAD_LEFT) : $code;
        $id = GeographicLocation::query()->where('level', GeographicLevel::City)->where('code', $code)->value('id');

        return $id === null ? 0 : (int) $id;
    }

    /** Id del cargo por nombre (sin distinguir mayúsculas); 0 si no existe, para que falle con un mensaje claro. */
    private function positionId(mixed $value): ?int
    {
        $name = trim((string) $value);

        if ($name === '') {
            return null;
        }

        // Nombre exacto o, si no existe, sin la anotación final entre paréntesis ("Aprendiz (crear el cargo)").
        foreach (array_unique([$name, trim((string) preg_replace('/\s*\([^)]*\)$/u', '', $name))]) as $candidate) {
            $id = HrCharacteristicOption::query()
                ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($candidate)])
                ->value('id');

            if ($id !== null) {
                return (int) $id;
            }
        }

        return 0;
    }

    /**
     * Valor interno a partir del valor o la etiqueta (sin distinguir mayúsculas). Sin coincidencia devuelve el texto
     * (en minúscula para los enums, tal cual para los textos de Características) y la regla lo rechaza.
     *
     * @param  array<string, string>  $options
     */
    private function byLabel(string $value, array $options, bool $lowercase = true): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        foreach ($options as $key => $label) {
            if (mb_strtolower((string) $key) === mb_strtolower($value) || mb_strtolower($label) === mb_strtolower($value)) {
                return (string) $key;
            }
        }

        return $lowercase ? mb_strtolower($value) : $value;
    }
}

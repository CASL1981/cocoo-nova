<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Imports;

use App\Contracts\RowImporter;
use App\Enums\Status;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Administrative\App\Actions\SaveEvaluationCriterion;
use Modules\Administrative\App\Enums\ProviderImpact;
use Modules\Administrative\App\Enums\SupplyType;
use Modules\Administrative\App\Models\EvaluationCriterion;

/**
 * Importación de los criterios de evaluación de proveedores (FO-400-37). La comparten la pantalla y
 * EvaluationCriterionSeeder (hoja admin_evaluation_criteria de DB.xlsx).
 *
 * Clave: descripción (existente, aunque esté eliminada, se actualiza). Tipo, impacto y estado aceptan la etiqueta
 * (Bien, Alto, Activo) o el valor interno; el seguimiento debe ser una opción de Características.
 */
final class EvaluationCriterionImporter implements RowImporter
{
    /** La Action se instancia por defecto para poder crear el importador sin contenedor (pantalla y seeder). */
    public function __construct(private readonly SaveEvaluationCriterion $save = new SaveEvaluationCriterion) {}

    /** Modelo que ImportRows busca por la clave (incluidos eliminados) para decidir si crea o actualiza. */
    public function modelClass(): string
    {
        return EvaluationCriterion::class;
    }

    /** Columnas de la plantilla: campo => encabezado visible. */
    public function columns(): array
    {
        return [
            'supply_type' => 'Tipo de proveedor (Bien/Servicio)',
            'description' => 'Descripción del bien o servicio',
            'impact' => 'Impacto del proveedor (Alto/Medio/Bajo)',
            'follow_up' => 'Seguimiento y control',
            'status' => 'Estado',
        ];
    }

    /**
     * Columna clave del upsert: la descripción. ImportRows la busca por su valor exacto; la unicidad sin distinguir
     * mayúsculas la valida SaveEvaluationCriterion.
     */
    public function key(): string
    {
        return 'description';
    }

    /** Reglas por fila: todo obligatorio salvo el estado (vacío = conserva el actual, o el valor por defecto al crear). */
    public function rules(): array
    {
        return [
            'supply_type' => ['required', Rule::enum(SupplyType::class)],
            'description' => ['required', 'string', 'min:3', 'max:255'],
            'impact' => ['required', Rule::enum(ProviderImpact::class)],
            'follow_up' => ['required', 'string', Rule::in(array_keys(EvaluationCriterion::followUpOptions()))],
            'status' => ['nullable', Rule::enum(Status::class)],
        ];
    }

    /**
     * Traduce las etiquetas a valores internos: tipo, impacto y estado se pasan a su valor del enum (minúscula si no
     * coinciden); el seguimiento conserva el texto de la opción de Características.
     */
    public function prepare(array $row): array
    {
        foreach (['supply_type' => SupplyType::options(), 'impact' => ProviderImpact::options(), 'status' => Status::options()] as $field => $options) {
            if (is_string($row[$field] ?? null)) {
                $row[$field] = $this->byLabel($row[$field], $options);
            }
        }

        if (is_string($row['follow_up'] ?? null)) {
            // Se acepta sin distinguir mayúsculas y se guarda con el texto de la opción.
            $row['follow_up'] = $this->byLabel($row['follow_up'], EvaluationCriterion::followUpOptions(), lowercase: false);
        }

        return $row;
    }

    /** Guarda la fila validada con SaveEvaluationCriterion; un estado vacío no se envía para no pisar el actual. */
    public function save(array $data, ?Model $existing): void
    {
        if (array_key_exists('status', $data) && $data['status'] === null) {
            unset($data['status']);
        }

        $this->save->execute($data, $existing instanceof EvaluationCriterion ? $existing : null);
    }

    /**
     * Valor interno a partir de la etiqueta (sin distinguir mayúsculas ni espacios de más).
     *
     * Si no coincide ninguna etiqueta devuelve el texto depurado: en minúscula ($lowercase = true, por defecto, para
     * que coincida con los valores de los enums) o tal cual (false, para textos de Características).
     *
     * @param  array<string, string>  $options
     */
    private function byLabel(string $value, array $options, bool $lowercase = true): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        foreach ($options as $key => $label) {
            if (mb_strtolower($label) === mb_strtolower($value)) {
                return (string) $key;
            }
        }

        return $lowercase ? mb_strtolower($value) : $value;
    }
}

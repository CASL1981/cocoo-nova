<?php

declare(strict_types=1);

namespace App\Imports;

use App\Actions\EconomicActivities\SaveEconomicActivity;
use App\Contracts\RowImporter;
use App\Enums\Status;
use App\Models\EconomicActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Importación masiva de actividades económicas CIIU (Configuración → Actividades económicas).
 *
 * Clave: código. Si existe (aunque esté eliminada) se actualiza; si no, se crea. Un estado vacío
 * conserva el actual (una nueva nace activa). Pensada para cargar el listado que publica la DIAN.
 */
final class EconomicActivityImporter implements RowImporter
{
    public function __construct(private readonly SaveEconomicActivity $saveActivity = new SaveEconomicActivity) {}

    public function modelClass(): string
    {
        return EconomicActivity::class;
    }

    public function columns(): array
    {
        return [
            'code' => 'Código',
            'description' => 'Descripción',
            'status' => 'Estado',
        ];
    }

    public function key(): string
    {
        return 'code';
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.EconomicActivity::CODE_REGEX],
            'description' => ['required', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(Status::class)],
        ];
    }

    /**
     * Estado por valor o etiqueta (sin distinguir mayúsculas); código con ceros a la izquierda (Excel los quita).
     *
     * Ejemplos: "Activo", "ACTIVO" o "active" → "active"; un texto desconocido queda en
     * minúsculas y Rule::enum rechaza la fila. Código "111" → "0111", "11" → "0011"
     * (los CIIU tienen 4 dígitos); "0111" o códigos de 4 dígitos no cambian.
     * La rama is_int no se alcanza desde ImportRows (normalize ya convierte números en texto).
     */
    public function prepare(array $row): array
    {
        if (is_string($row['status'] ?? null)) {
            $byLabel = array_change_key_case(array_flip(Status::options()));
            $row['status'] = $byLabel[mb_strtolower($row['status'])] ?? mb_strtolower($row['status']);
        }

        if (is_int($row['code'] ?? null) || (is_string($row['code'] ?? null) && preg_match('/^\d{1,3}$/', $row['code']))) {
            $row['code'] = str_pad((string) $row['code'], 4, '0', STR_PAD_LEFT);
        }

        return $row;
    }

    /**
     * Guarda con SaveEconomicActivity (que bloquea cambiar el código si está en uso).
     * Estado vacío: se quita del arreglo para conservar el actual; una nueva toma el
     * valor por defecto de la columna (activa).
     */
    public function save(array $data, ?Model $existing): void
    {
        if (($data['status'] ?? null) === null) {
            unset($data['status']);
        }

        $this->saveActivity->execute($data, $existing instanceof EconomicActivity ? $existing : null);
    }
}

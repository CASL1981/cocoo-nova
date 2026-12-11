<?php

declare(strict_types=1);

namespace App\Imports;

use App\Actions\Holidays\SaveHoliday;
use App\Contracts\RowImporter;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Importación masiva de festivos (Configuración → Festivos). Clave: fecha; si existe (aunque esté
 * eliminada) se actualiza su nombre, si no se crea.
 */
final class HolidayImporter implements RowImporter
{
    public function __construct(private readonly SaveHoliday $saveHoliday = new SaveHoliday) {}

    public function modelClass(): string
    {
        return Holiday::class;
    }

    public function columns(): array
    {
        return [
            'date' => 'Fecha',
            'name' => 'Nombre',
        ];
    }

    public function key(): string
    {
        return 'date';
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:150'],
        ];
    }

    /**
     * Fecha a Y-m-d: Excel entrega las celdas de fecha como número de serie; en texto se acepta
     * Y-m-d o d/m/Y. Si no se reconoce se deja tal cual para que la validación rechace la fila.
     *
     * Ejemplos: 46023 (serie de Excel = días desde el 30/12/1899) → "2026-01-01";
     * "6/1/2026" → "2026-01-06"; "31/02/2026" → se deja igual y la fila falla
     * (aquí no se corre al mes siguiente); "2026-01-06" pasa sin cambios.
     */
    public function prepare(array $row): array
    {
        $value = is_scalar($row['date'] ?? null) ? trim((string) $row['date']) : '';

        try {
            if ($value !== '' && ctype_digit($value)) {
                $row['date'] = CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((int) $value))->format('Y-m-d');
            } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $parts) === 1
                && checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3])) {
                // checkdate evita que una fecha imposible (31/02) se corra en silencio al mes siguiente.
                $row['date'] = sprintf('%04d-%02d-%02d', $parts[3], $parts[2], $parts[1]);
            }
        } catch (Throwable) {
            // Se conserva el valor original: la validación informa la fila.
        }

        return $row;
    }

    /** Guarda con SaveHoliday; una fecha existente (aunque esté eliminada) solo cambia su nombre. */
    public function save(array $data, ?Model $existing): void
    {
        $this->saveHoliday->execute($data, $existing instanceof Holiday ? $existing : null);
    }
}

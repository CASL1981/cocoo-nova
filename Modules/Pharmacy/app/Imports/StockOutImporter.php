<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Imports;

use App\Contracts\RowImporter;
use App\Enums\Status;
use App\Models\CharacteristicOption;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Pharmacy\App\Actions\SaveStockOut;
use Modules\Pharmacy\App\Livewire\Forms\StockOutForm;
use Modules\Pharmacy\App\Models\StockOut;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Importación masiva de agotados desde la pantalla de Agotados.
 *
 * Clave: código genérico. Un genérico tiene un solo agotado: si ya existe
 * (aunque esté eliminado lógicamente) se actualiza con la nueva circular;
 * si no, se crea. Actualizar uno eliminado no lo restaura: sigue eliminado.
 *
 * Como hay clave, ImportRows solo valida y escribe las columnas presentes en el
 * archivo: una columna ausente no se toca al actualizar (al crear, ImportRows exige
 * las obligatorias). Un código genérico tiene como máximo un agotado activo, pero puede
 * repetirse en inactivos o eliminados: si hay varios, se actualiza el activo.
 * La usa la página pharmacy::pages.stock-out-index.
 */
final class StockOutImporter implements RowImporter
{
    public function __construct(private readonly SaveStockOut $saveStockOut = new SaveStockOut) {}

    public function modelClass(): string
    {
        return StockOut::class;
    }

    public function columns(): array
    {
        return [
            'generic_code' => 'Código genérico',
            'generic_name' => 'Nombre genérico',
            'product_name' => 'Producto',
            'brand' => 'Marca',
            'classification' => 'Clasificación',
            'circular_number' => 'Número de circular',
            'circular_date' => 'Fecha de circular',
            'status' => 'Estado',
        ];
    }

    /** Columna de upsert: busca el agotado existente por generic_code (incluye eliminados). */
    public function key(): string
    {
        return 'generic_code';
    }

    public function rules(): array
    {
        // El estado es opcional: vacío crea el agotado activo y no cambia uno existente.
        return [...StockOutForm::fieldRules(), 'status' => ['nullable', Rule::enum(Status::class)]];
    }

    /**
     * Normaliza estado (valor o etiqueta), clasificación (sin distinguir mayúsculas)
     * y fecha de circular (fecha de Excel, d/m/Y o Y-m-d) antes de validar.
     *
     * Ej.: estado "Inactivo" → "inactive"; clasificación "vital" → "VITAL" (si esa es la
     * opción activa); fecha 46000 (serie de Excel) → "2025-12-09"; "05/03/2026" → "2026-03-05".
     */
    public function prepare(array $row): array
    {
        if (is_string($row['status'] ?? null)) {
            $byLabel = array_change_key_case(array_flip(Status::options()));
            $row['status'] = $byLabel[mb_strtolower($row['status'])] ?? mb_strtolower($row['status']);
        }

        if (is_string($row['classification'] ?? null)) {
            $options = CharacteristicOption::forCharacteristicCode(StockOut::CLASSIFICATION_CHARACTERISTIC_CODE)->keys()->all();
            $byLower = array_combine(array_map('mb_strtolower', $options), $options);
            $row['classification'] = $byLower[mb_strtolower($row['classification'])] ?? $row['classification'];
        }

        if (is_string($row['circular_date'] ?? null)) {
            $row['circular_date'] = $this->normalizeDate($row['circular_date']);
        }

        return $row;
    }

    /**
     * Crea o actualiza con SaveStockOut. Estado vacío se descarta: al crear aplica el
     * valor por defecto de la columna (active) y al actualizar se conserva el actual.
     */
    public function save(array $data, ?Model $existing): void
    {
        if (($data['status'] ?? null) === null) {
            unset($data['status']);
        }

        // Con agotados repetidos del mismo código (inactivos o eliminados), se actualiza el activo si lo hay.
        $active = StockOut::query()->active()->where('generic_code', $data['generic_code'])->first();

        $this->saveStockOut->execute($data, $active ?? ($existing instanceof StockOut ? $existing : null));
    }

    /**
     * Convierte la fecha a Y-m-d. Excel entrega las celdas de fecha como número de serie
     * (ya convertido a texto por ImportRows); en texto se acepta d/m/Y (formato local). Un día que no
     * existe en el mes pasa al día 1 del mes siguiente (31/02/2026 → 01/03/2026); un mes fuera de 1..12 o
     * un texto que no se reconoce se devuelve tal cual para que la validación lo rechace.
     */
    private function normalizeDate(string $value): string
    {
        try {
            // Serie de Excel: días desde 1900-01-00 (ej. 46000 = 09/12/2025).
            if (ctype_digit($value)) {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((int) $value))->format('Y-m-d');
            }

            if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $parts) === 1) {
                [, $day, $month, $year] = array_map('intval', $parts);

                if ($day < 1 || $day > 31 || $month < 1 || $month > 12) {
                    return $value;
                }

                // Día que no existe en el mes → día 1 del mes siguiente (decisión del 2026-12-09).
                // Ej.: 31/02/2026 → 2026-03-01; 31/04/2026 → 2026-05-01.
                $firstOfMonth = CarbonImmutable::create($year, $month, 1);

                return $day > $firstOfMonth->daysInMonth
                    ? $firstOfMonth->addMonthNoOverflow()->format('Y-m-d')
                    : $firstOfMonth->setDay($day)->format('Y-m-d');
            }
        } catch (Throwable) {
            return $value;
        }

        return $value;
    }
}

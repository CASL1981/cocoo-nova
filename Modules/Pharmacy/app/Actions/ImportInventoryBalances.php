<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Actions;

use App\Actions\Imports\ImportResult;
use App\Imports\SheetRowsImport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Exceptions\NoTypeDetectedException;
use Modules\Pharmacy\App\Models\InventoryBalance;
use Modules\Shopping\App\Models\Product;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;

/**
 * Carga el inventario disponible de Oficina Principal desde el archivo del ERP (ispl).
 *
 * - Solo se leen ProductId (ítem), ProductName y Disponible (no BalanceQuantity, que
 *   incluye lo separado). Un ítem llega en varias filas (lotes y localizaciones):
 *   el disponible se suma por ítem y los ítems con total 0 se descartan.
 * - Los ítems se homologan con el catálogo por shopping_products.item; los que no
 *   existen se guardan sin producto y no se cruzan con los pendientes.
 * - Todo o nada: si alguna fila es inválida no se carga nada. La carga reemplaza por
 *   completo la anterior, con lo que lo asignado (assigned_quantity) vuelve a cero
 *   (el archivo nuevo del ERP ya refleja lo que se despachó antes).
 *
 * Ej.: ítem 501 en tres filas con Disponible 10, 0 y 5 → una fila con available_quantity 15.
 *
 * La usa la pantalla inventory-balances.index (permiso inventory-balances-import).
 */
final class ImportInventoryBalances
{
    /** Columnas del ERP, tal como quedan tras el formateador de encabezados (slug): "ProductId" → "productid". */
    private const ITEM_COLUMN = 'productid';

    /** Nombre del ítem en el ERP; opcional, solo informativo. */
    private const NAME_COLUMN = 'productname';

    private const AVAILABLE_COLUMN = 'disponible';

    /** Tope de mensajes de error mostrados; el resto se resume en "… y N error(es) más". */
    private const MAX_ERRORS = 100;

    /** La fila 1 es el encabezado: el índice 0 de los datos es la fila 2 del archivo. */
    private const FIRST_DATA_ROW = 2;

    /**
     * Lee, valida y reemplaza la carga vigente.
     *
     * $cutOffDate es la fecha de corte del archivo del ERP (informativa, se guarda en cada fila).
     * Errores de lectura, columnas faltantes, filas inválidas o un archivo sin ítems con
     * disponible > 0 devuelven el ImportResult con errores y no modifican la carga vigente.
     * Si todo es válido, devuelve en created la cantidad de ítems cargados.
     */
    public function execute(string|UploadedFile $file, CarbonImmutable $cutOffDate, User $actor): ImportResult
    {
        try {
            $rows = SheetRowsImport::read($file);
        } catch (NoTypeDetectedException|SpreadsheetException) {
            return new ImportResult(errors: ['No se pudo leer el archivo: verifique que sea un Excel (.xlsx) o CSV válido.']);
        }

        if ($rows === []) {
            return new ImportResult(errors: ['El archivo no contiene registros para importar.']);
        }

        $missing = array_diff([self::ITEM_COLUMN, self::AVAILABLE_COLUMN], array_map('strval', array_keys($rows[0])));
        if ($missing !== []) {
            return new ImportResult(errors: ['El archivo no contiene las columnas obligatorias ProductId y Disponible del ERP.']);
        }

        [$totals, $names, $errors] = $this->aggregate($rows);

        if ($errors !== []) {
            return new ImportResult(errors: $errors);
        }

        $totals = array_filter($totals, fn (int $quantity): bool => $quantity > 0);

        if ($totals === []) {
            return new ImportResult(errors: ['El archivo no contiene ítems con cantidad disponible.']);
        }

        $this->replace($totals, $names, $cutOffDate, $actor);

        return new ImportResult(created: count($totals));
    }

    /**
     * Valida cada fila y suma el disponible por ítem.
     *
     * Reglas por fila: ProductId entero > 0 y Disponible entero ≥ 0 (un Disponible negativo
     * rechaza todo el archivo con un mensaje que indica el ítem y el valor). Devuelve [totales por ítem, primer nombre leído por ítem
     * (máx. 255 caracteres), errores "Fila N: ..."].
     *
     * @param  list<array<string|int, mixed>>  $rows
     * @return array{0: array<int, int>, 1: array<int, string|null>, 2: list<string>}
     */
    private function aggregate(array $rows): array
    {
        $totals = [];
        $names = [];
        $errors = [];
        $errorCount = 0;

        foreach ($rows as $index => $row) {
            $line = $index + self::FIRST_DATA_ROW;
            $item = $this->integerValue($row[self::ITEM_COLUMN] ?? null);
            $available = $this->integerValue($row[self::AVAILABLE_COLUMN] ?? null);

            // Filas vacías (p. ej. el final de la hoja) se ignoran.
            if (($row[self::ITEM_COLUMN] ?? null) === null && ($row[self::AVAILABLE_COLUMN] ?? null) === null) {
                continue;
            }

            $messages = [];
            if ($item === null || $item <= 0) {
                $messages[] = 'el ProductId debe ser un número entero.';
            }
            if ($available === null) {
                $messages[] = 'el Disponible debe ser un número entero mayor o igual a cero.';
            } elseif ($available < 0) {
                // Un negativo rechaza la carga completa (decisión del 2026-12-09) y se indica cuál es para corregirlo en el ERP.
                $messages[] = 'el Disponible del ítem '.($item ?? '?')." es negativo ({$available}): corríjalo en el ERP y vuelva a generar el archivo. La carga no se aplicó.";
            }

            foreach ($messages as $message) {
                if (++$errorCount <= self::MAX_ERRORS) {
                    $errors[] = "Fila {$line}: {$message}";
                }
            }

            if ($messages === []) {
                $key = (int) $item;
                $totals[$key] = ($totals[$key] ?? 0) + (int) $available;
                $name = $row[self::NAME_COLUMN] ?? null;
                $names[$key] ??= is_string($name) ? mb_substr(trim($name), 0, 255) : null;
            }
        }

        if ($errorCount > self::MAX_ERRORS) {
            $errors[] = '… y '.($errorCount - self::MAX_ERRORS).' error(es) más.';
        }

        return [$totals, $names, $errors];
    }

    /**
     * Entero desde la celda (Excel entrega 10 o 10.0); null si no es un entero.
     * Acepta textos como "10", "-3" o "10.00"; rechaza "10.5", "1.000" o vacío.
     */
    private function integerValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        if (is_string($value) && preg_match('/^\s*-?\d+(\.0+)?\s*$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * Reemplaza la carga vigente por la nueva dentro de una transacción.
     *
     * Homologa cada ítem con shopping_products.item (comparación exacta como texto, en
     * bloques de 1.000 para no exceder el límite de parámetros) y copia su generic_code;
     * sin coincidencia, product_id y generic_code quedan en null (no suman al saldo).
     * Todas las filas nacen con assigned_quantity 0 y el mismo created_at, que
     * AssignSentQuantity usa como fecha de la carga vigente. Inserta en bloques de 500.
     *
     * @param  array<int, int>  $totals
     * @param  array<int, string|null>  $names
     */
    private function replace(array $totals, array $names, CarbonImmutable $cutOffDate, User $actor): void
    {
        /** @var Collection<string, Product> $products */
        $products = new Collection;
        foreach (array_chunk(array_keys($totals), 1000) as $chunk) {
            $found = Product::query()->whereIn('item', array_map('strval', $chunk))->get(['id', 'item', 'generic_code']);
            $products = $products->replace($found->keyBy(fn (Product $product): string => (string) $product->item));
        }

        $now = now();
        $records = [];
        foreach ($totals as $item => $quantity) {
            $product = $products->get((string) $item);
            $records[] = [
                'item' => (string) $item,
                'product_name' => $names[$item] ?? null,
                'product_id' => $product?->id,
                'generic_code' => $product?->generic_code,
                'available_quantity' => $quantity,
                'assigned_quantity' => 0,
                'cut_off_date' => $cutOffDate->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
                'created_by' => $actor->id,
            ];
        }

        DB::transaction(function () use ($records): void {
            InventoryBalance::query()->delete();

            foreach (array_chunk($records, 500) as $chunk) {
                InventoryBalance::query()->insert($chunk);
            }
        });
    }
}

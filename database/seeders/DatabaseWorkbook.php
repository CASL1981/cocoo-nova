<?php

declare(strict_types=1);

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Lector de database/DB.xlsx, la fuente de los datos reales de la carga inicial: cada hoja se llama
 * como la tabla que alimenta (users, providers, administrative_articles…).
 *
 * El archivo tiene datos reales: está fuera de git (.gitignore) y se copia a cada ambiente.
 *
 * Lo usan UserSeeder, ProcessDirectorSeeder, ProviderSeeder y los seeders de los módulos (artículos,
 * listas de precios, criterios, historial de requisiciones…). Solo lee: nunca escribe el archivo.
 */
final class DatabaseWorkbook
{
    /** Nombre del archivo dentro de database/. */
    public const FILE = 'DB.xlsx';

    /** Ruta absoluta de database/DB.xlsx. */
    public static function path(): string
    {
        return database_path(self::FILE);
    }

    /** Indica si el archivo está en este equipo (algunos seeders usan factories cuando falta). */
    public static function exists(): bool
    {
        return is_file(self::path());
    }

    /** Indica si el archivo existe y tiene la hoja (para cargas cuyas hojas se agregan después, como la de clientes). */
    public static function hasSheet(string $sheet): bool
    {
        return self::exists() && in_array($sheet, IOFactory::createReader('Xlsx')->listWorksheetNames(self::path()), true);
    }

    /**
     * Filas de una hoja como arreglos por encabezado (sin " *" ni espacios sobrantes), sin las filas
     * cuya primera celda está vacía. Lee solo esa hoja y solo valores (rápido con el archivo grande).
     *
     * Ejemplo: encabezados "email *" y "name" con la fila "a@b.co | ANA" → ['email' => 'a@b.co', 'name' => 'ANA'].
     * Se quita todo "*" del encabezado (marca de obligatorio de la plantilla), las columnas sin
     * encabezado se descartan y los textos se recortan. Con setReadDataOnly las fechas llegan como
     * número de serie de Excel (ej. 46023 = 2026-01-01) y cada seeder las convierte.
     *
     * La clave de cada fila es su número real en Excel (fila 1 = encabezados, la primera de datos es la 2),
     * aunque se hayan omitido filas vacías antes (2026-12-10): los seeders la usan en sus avisos "fila N".
     * Ej.: datos en las filas 2, 3 y 5 (la 4 vacía) → claves 2, 3 y 5.
     *
     * Rechaza con RuntimeException si falta el archivo o la hoja.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rows(string $sheet): array
    {
        if (! self::exists()) {
            throw new RuntimeException('No existe '.self::path().': copie el archivo DB.xlsx con los datos de la carga inicial.');
        }

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheet]);

        $worksheet = $reader->load(self::path())->getSheetByName($sheet)
            ?? throw new RuntimeException("DB.xlsx no tiene la hoja \"{$sheet}\".");

        $data = $worksheet->toArray(null, false, false, false);
        $headers = array_map(fn ($header): string => trim(str_replace('*', '', (string) $header)), array_shift($data) ?? []);
        $rows = [];

        foreach ($data as $position => $raw) {
            // Primera celda vacía = fila en blanco o de notas: se omite.
            if (trim((string) ($raw[0] ?? '')) === '') {
                continue;
            }

            $row = [];
            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $value = $raw[$index] ?? null;
                    $row[$header] = is_string($value) ? trim($value) : $value;
                }
            }
            // $data empieza en la fila 2 de Excel (la 1 eran los encabezados).
            $rows[$position + 2] = $row;
        }

        return $rows;
    }

    /**
     * Fecha de una celda como 'Y-m-d' (2026-12-10: un solo lector para los seeders). Acepta:
     * - número de serie de Excel (ej. 46023 → 2026-01-01);
     * - texto AAAA-MM-DD (ej. "2026-03-15");
     * - texto DD/MM/AAAA, el formato local (ej. "05/01/2026" → 2026-01-05, nunca mes/día).
     * Vacía → null. Otro formato o una fecha imposible (31/02/2026) → RuntimeException con el texto, para que
     * el seeder la informe con su fila en lugar de cargar una fecha equivocada.
     */
    public static function date(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        $text = trim((string) $value);

        // [año, mes, día] según el formato; checkdate() rechaza las fechas imposibles (31/02).
        $parts = match (true) {
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) === 1 => [(int) $m[1], (int) $m[2], (int) $m[3]],
            preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $m) === 1 => [(int) $m[3], (int) $m[2], (int) $m[1]],
            default => null,
        };

        if ($parts !== null && checkdate($parts[1], $parts[2], $parts[0])) {
            return sprintf('%04d-%02d-%02d', ...$parts);
        }

        throw new RuntimeException("Fecha no válida: \"{$text}\" (use AAAA-MM-DD o DD/MM/AAAA).");
    }
}

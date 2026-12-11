<?php

namespace App\Actions\Imports;

use App\Contracts\RowImporter;
use App\Imports\SheetRowsImport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Exceptions\NoTypeDetectedException;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;

/**
 * Importa un archivo Excel/CSV con la definición de un RowImporter.
 *
 * Política "todo o nada": primero se valida el archivo completo y, solo si
 * ninguna fila tiene errores, se guardan todas dentro de una transacción.
 * Los registros existentes (misma clave, incluidos los eliminados) se
 * actualizan; los demás se crean. Sin clave, todas las filas se crean.
 *
 * Flujo de execute():
 *  1. Lee la hoja (SheetRowsImport): encabezados de la fila 1 como claves.
 *  2. Toma solo las columnas aceptadas por el importador que trae el archivo ($present).
 *  3. Valida fila por fila (normalize → prepare → reglas de las columnas presentes → clave repetida).
 *  4. Busca los existentes por clave y valida en las filas NUEVAS las reglas de las columnas ausentes.
 *  5. Con cualquier error devuelve solo los mensajes (nada se guarda); sin errores guarda todo en
 *     una transacción llamando a RowImporter::save() (que delega en la Action de escritura).
 * La usan las pantallas (trait ImportsRows) y los seeders que cargan DB.xlsx.
 */
final class ImportRows
{
    /** Máximo de mensajes devueltos para no saturar la pantalla. */
    private const MAX_ERRORS = 100;

    /** La fila 1 es el encabezado: el primer registro está en la fila 2. */
    private const FIRST_DATA_ROW = 2;

    /**
     * Importa el archivo completo o no importa nada.
     *
     * Rechaza sin guardar cuando: el archivo no se puede leer, no tiene filas, falta la
     * columna clave (si el importador tiene clave) o alguna fila tiene errores.
     * Ej.: 50 filas, la 7 con un error → ImportResult con ["Fila 7: ..."] y 0 guardados.
     * Los errores se recortan a MAX_ERRORS + 1 (los 100 primeros más la línea "… y N error(es) más").
     *
     * @param  string|UploadedFile  $file  Archivo subido o ruta en disco (seeders).
     * @param  string|null  $sheet  Nombre de la hoja a leer; null toma la primera.
     */
    public function execute(RowImporter $importer, string|UploadedFile $file, ?string $sheet = null): ImportResult
    {
        try {
            $rows = SheetRowsImport::read($file, $sheet);
        } catch (NoTypeDetectedException|SpreadsheetException) {
            return new ImportResult(errors: ['No se pudo leer el archivo: verifique que sea un Excel (.xlsx) o CSV válido.']);
        }

        if ($rows === []) {
            return new ImportResult(errors: ['El archivo no contiene registros para importar.']);
        }

        $columns = $importer->columns();
        $key = $importer->key();

        // Solo se procesan las columnas aceptadas que trae el archivo: una columna
        // ausente no se toca al actualizar (no se borra su valor).
        $present = array_values(array_intersect(array_keys($columns), array_map('strval', array_keys($rows[0]))));

        if ($key !== null && ! in_array($key, $present, true)) {
            return new ImportResult(errors: ["El archivo no contiene la columna obligatoria \"{$key}\". Descargue la plantilla."]);
        }

        [$valid, $errors, $lines] = $this->validate($importer, $rows, $present, $columns, $key);

        $existing = $key === null ? new Collection : $this->existing($importer->modelClass(), $key, array_column($valid, $key));

        if ($key !== null) {
            $errors = [...$errors, ...$this->validateNewRows($importer, $valid, $lines, $present, $columns, $key, $existing)];
        }

        if ($errors !== []) {
            return new ImportResult(errors: $this->capErrors($errors));
        }

        return $this->persist($importer, $valid, $key, $existing);
    }

    /**
     * Deja los primeros MAX_ERRORS mensajes y resume el resto en una línea, contando todos (los de cada fila y
     * los de los registros nuevos). Ej.: 130 errores → 100 mensajes + "… y 30 error(es) más."
     *
     * @param  list<string>  $errors
     * @return list<string>
     */
    private function capErrors(array $errors): array
    {
        if (count($errors) <= self::MAX_ERRORS) {
            return $errors;
        }

        return [...array_slice($errors, 0, self::MAX_ERRORS), '… y '.(count($errors) - self::MAX_ERRORS).' error(es) más.'];
    }

    /**
     * Forma de comparar claves (2026-12-10): sin espacios alrededor y sin distinguir mayúsculas, igual que la
     * intercalación de MySQL que usa la búsqueda. Ej.: 'co-ant' y 'CO-ANT ' son la misma clave; sin esto, la
     * fila no encontraba el registro existente y fallaba al insertarlo con un error de base de datos.
     */
    private static function keyOf(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /**
     * Las filas que crean un registro (su clave no existe) validan también las reglas de las columnas que el
     * archivo no trae: sin esto, un registro nuevo sin una columna obligatoria fallaba al insertar con un error
     * de base de datos en lugar de un "Fila N" (decisión del 2026-12-09).
     * Ej.: archivo de agotados solo con generic_code y circular_number; el código 999 no existe →
     * "Fila 3: El campo Nombre genérico es obligatorio." Las filas que actualizan no cambian: lo ausente no se toca.
     *
     * @param  list<array<string, mixed>>  $valid
     * @param  list<int>  $lines  Número de fila del archivo de cada fila válida.
     * @param  list<string>  $present
     * @param  array<string, string>  $columns
     * @param  Collection<string, Model>  $existing
     * @return list<string>
     */
    private function validateNewRows(RowImporter $importer, array $valid, array $lines, array $present, array $columns, string $key, Collection $existing): array
    {
        $absentRules = array_diff_key($importer->rules(), array_flip($present));

        if ($absentRules === []) {
            return [];
        }

        $errors = [];

        foreach ($valid as $index => $row) {
            if ($existing->has(self::keyOf($row[$key]))) {
                continue;
            }

            foreach (Validator::make($row, $absentRules, [], $columns)->errors()->all() as $message) {
                $errors[] = "Fila {$lines[$index]}: {$message} (registro nuevo: incluya la columna en el archivo).";
            }
        }

        return $errors;
    }

    /**
     * Normaliza y valida cada fila; devuelve [filas válidas, errores].
     *
     * @param  list<array<string|int, mixed>>  $rows
     * @param  list<string>  $present
     * @param  array<string, string>  $columns
     * @return array{0: list<array<string, mixed>>, 1: list<string>, 2: list<int>} Filas válidas, errores y número de fila de cada válida.
     */
    private function validate(RowImporter $importer, array $rows, array $present, array $columns, ?string $key): array
    {
        // Al actualizar, una columna ausente no se toca; al solo crear, todas sus reglas aplican
        // (una columna obligatoria que falte en el archivo se reporta en cada fila).
        $rules = $key === null ? $importer->rules() : array_intersect_key($importer->rules(), array_flip($present));
        $valid = [];
        $lines = [];
        $errors = [];
        $seenKeys = [];

        foreach ($rows as $index => $raw) {
            // Índice 0 del arreglo = fila 2 de Excel (la 1 es el encabezado).
            $line = $index + self::FIRST_DATA_ROW;
            $row = $this->normalize($raw, $present);

            // Fila totalmente vacía (ej. filas con formato al final de la hoja): se ignora sin error.
            if (array_filter($row, fn ($value) => $value !== null) === []) {
                continue;
            }

            // prepare() convierte etiquetas en valores (ej. "Activo" → active) antes de validar;
            // $columns da los nombres legibles de los campos en los mensajes.
            $row = $importer->prepare($row);
            $messages = Validator::make($row, $rules, [], $columns)->errors()->all();

            // La clave no puede repetirse dentro del mismo archivo: la segunda aparición es error.
            // Sin distinguir mayúsculas (keyOf): 'abc' y 'ABC' son la misma clave.
            $keyValue = $key === null ? null : ($row[$key] ?? null);
            $keyCompare = $keyValue === null ? null : self::keyOf($keyValue);
            if ($keyCompare !== null && isset($seenKeys[$keyCompare])) {
                $messages[] = "El valor \"{$keyValue}\" de {$columns[$key]} está repetido en la fila {$seenKeys[$keyCompare]}.";
            } elseif ($keyCompare !== null) {
                $seenKeys[$keyCompare] = $line;
            }

            // Todos los errores; capErrors() deja los MAX_ERRORS primeros al final.
            foreach ($messages as $message) {
                $errors[] = "Fila {$line}: {$message}";
            }

            if ($messages === []) {
                $valid[] = $row;
                $lines[] = $line;
            }
        }

        return [$valid, $errors, $lines];
    }

    /**
     * Recorta textos, convierte "NULL"/vacío en null y los números en texto
     * (Excel entrega códigos como 1 o 19.0 aunque la columna sea de texto).
     *
     * Ejemplos: "  ABC " → "ABC"; "" o "null" → null; 19.0 → "19"; 1234 → "1234";
     * 0.19 → "0.19". Ojo: un código con ceros a la izquierda guardado como número en
     * Excel llega sin ellos (0111 → "111"); cada importador los completa en prepare().
     *
     * @param  array<string|int, mixed>  $raw
     * @param  list<string>  $present
     * @return array<string, mixed>
     */
    private function normalize(array $raw, array $present): array
    {
        $row = [];

        foreach ($present as $field) {
            $value = $raw[$field] ?? null;

            if (is_string($value)) {
                $value = trim($value);
                $value = ($value === '' || strcasecmp($value, 'NULL') === 0) ? null : $value;
            } elseif (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
                $value = (string) (int) $value;
            } elseif (is_int($value) || is_float($value)) {
                $value = (string) $value;
            }

            $row[$field] = $value;
        }

        return $row;
    }

    /**
     * Guarda todas las filas ya validadas en una sola transacción: si save() lanza una
     * excepción en cualquier fila, se revierte todo lo guardado.
     * Con modelo existente cuenta como actualizado; sin él, como creado.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<string, Model>  $existing  Registros existentes por clave (vacía sin clave).
     */
    private function persist(RowImporter $importer, array $rows, ?string $key, Collection $existing): ImportResult
    {
        return DB::transaction(function () use ($importer, $rows, $key, $existing): ImportResult {
            $created = 0;
            $updated = 0;

            foreach ($rows as $row) {
                $model = $key === null ? null : $existing->get(self::keyOf($row[$key]));

                // Un registro existente conserva su clave tal como está guardada (ej. 'GX10' aunque el archivo
                // traiga 'gx10'): la clave solo identifica, no se reescribe con otras mayúsculas.
                if ($model !== null) {
                    $row[$key] = $model->getRawOriginal($key);
                }
                $importer->save($row, $model);
                $model === null ? $created++ : $updated++;
            }

            return new ImportResult($created, $updated);
        });
    }

    /**
     * Registros ya existentes indexados por la clave, cargados en bloques.
     *
     * Bloques de 1.000 claves por consulta para no exceder el límite de parámetros de
     * whereIn (ej. 2.500 filas = 3 consultas).
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<int, mixed>  $keys
     * @return Collection<string, Model>
     */
    private function existing(string $modelClass, string $key, array $keys): Collection
    {
        // Incluye los eliminados lógicamente: la clave sigue ocupada y se actualizan.
        $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);
        $found = new Collection;

        foreach (array_chunk($keys, 1000) as $chunk) {
            $query = $modelClass::query();

            if ($softDeletes) {
                $query->withoutGlobalScope(SoftDeletingScope::class);
            }

            // MySQL ya compara sin distinguir mayúsculas; SQLite (las pruebas) no, por eso se busca cada clave tal
            // cual, en minúsculas y en mayúsculas (sin SQL crudo). El índice final usa keyOf().
            $variants = [];
            foreach ($chunk as $value) {
                $text = trim((string) $value);
                array_push($variants, $text, mb_strtolower($text), mb_strtoupper($text));
            }

            foreach ($query->whereIn($key, array_values(array_unique($variants)))->get() as $model) {
                // Valor crudo de la BD: un accessor o cast (ej. fecha → Carbon) no debe cambiar la clave de búsqueda.
                $found->put(self::keyOf($model->getRawOriginal($key)), $model);
            }
        }

        return $found;
    }
}

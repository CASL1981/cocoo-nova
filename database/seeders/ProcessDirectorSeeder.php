<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SubstitutionScope;
use App\Models\Process;
use App\Models\ProcessSubstitution;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Directores de los procesos y reemplazos desde database/DB.xlsx (decisión del usuario del 2026-11-19): con
 * ellos funciona la revisión de requisiciones desde la primera carga.
 *
 * - Hoja "processes": name (nombre exacto del proceso) y director_identification (cédula del usuario; vacía
 *   conserva el director actual).
 * - Hoja "process_substitutions": process, substitute_identification, scope ("Todas las funciones" o "Solo
 *   requisiciones"), starts_on (vacío = hoy), ends_on (vacío = permanente) y observations. Las filas sin cédula
 *   se omiten. Idempotente: un reemplazo se identifica por proceso, reemplazo y fecha de inicio
 *   (con starts_on vacío la fecha es la del día en que corre, así que solo es idempotente el mismo día).
 *
 * Un proceso o una cédula que no existe detiene toda la siembra con RuntimeException (dato mal escrito
 * en la hoja). Requiere los procesos (ProcessSeeder) y los usuarios (UserSeeder).
 */
final class ProcessDirectorSeeder extends Seeder
{
    /**
     * Asigna directores y crea o actualiza reemplazos. Los números de fila de los mensajes son
     * su número real en Excel (clave de DatabaseWorkbook::rows()).
     */
    public function run(): void
    {
        // Procesos por nombre exacto y usuarios por cédula (identification => id).
        $processes = Process::query()->get()->keyBy('name');
        $users = User::query()->pluck('id', 'identification');
        $directors = 0;

        foreach (DatabaseWorkbook::rows('processes') as $index => $row) {
            $line = $index;
            $process = $processes->get((string) $row['name']) ?? throw new RuntimeException("processes, fila {$line}: no existe el proceso \"{$row['name']}\".");
            $identification = trim((string) ($row['director_identification'] ?? ''));

            if ($identification === '') {
                continue;
            }

            $process->update(['director_id' => $users[$identification] ?? throw new RuntimeException("processes, fila {$line}: no existe el usuario con identificación {$identification}.")]);
            $directors++;
        }

        $substitutions = 0;
        // Etiqueta en minúsculas => valor del enum: "solo requisiciones" => 'requisitions'. Un texto
        // vacío o desconocido en la columna scope toma "Todas las funciones" (SubstitutionScope::All).
        $scopes = array_flip(array_map('mb_strtolower', SubstitutionScope::options()));

        foreach (DatabaseWorkbook::rows('process_substitutions') as $index => $row) {
            $line = $index;
            $identification = trim((string) ($row['substitute_identification'] ?? ''));

            if ($identification === '') {
                $this->command->warn("process_substitutions, fila {$line}: sin cédula del reemplazo, se omite.");

                continue;
            }

            $process = $processes->get((string) $row['process']) ?? throw new RuntimeException("process_substitutions, fila {$line}: no existe el proceso \"{$row['process']}\".");
            $substituteId = $users[$identification] ?? throw new RuntimeException("process_substitutions, fila {$line}: no existe el usuario con identificación {$identification}.");
            // Acepta la etiqueta ("Solo requisiciones") o el valor interno ("requisitions"); otro texto = Todas las funciones.
            $rawScope = mb_strtolower(trim((string) ($row['scope'] ?? '')));
            $scope = $scopes[$rawScope] ?? (SubstitutionScope::tryFrom($rawScope) ?? SubstitutionScope::All)->value;
            $startsOn = self::date($row['starts_on'] ?? null);
            $values = ['ends_on' => self::date($row['ends_on'] ?? null)?->toDateString(), 'scope' => $scope,
                'observations' => filled($row['observations'] ?? null) ? (string) $row['observations'] : null];

            if ($startsOn !== null) {
                ProcessSubstitution::query()->updateOrCreate(
                    ['process_id' => $process->id, 'substitute_id' => $substituteId, 'starts_on' => $startsOn->toDateString()],
                    $values,
                );
            } else {
                // Sin fecha de inicio (2026-12-10): se actualiza el reemplazo más reciente de ese proceso y persona;
                // solo si no hay ninguno se crea desde hoy. Antes, correr el seeder otro día lo duplicaba.
                $existing = ProcessSubstitution::query()->where('process_id', $process->id)
                    ->where('substitute_id', $substituteId)->latest('starts_on')->first();

                $existing !== null
                    ? $existing->update($values)
                    : ProcessSubstitution::query()->create(['process_id' => $process->id, 'substitute_id' => $substituteId,
                        'starts_on' => CarbonImmutable::today()->toDateString(), ...$values]);
            }
            $substitutions++;
        }

        $this->command->info("Procesos desde DB.xlsx: {$directors} director(es) asignado(s), {$substitutions} reemplazo(s).");
    }

    /**
     * Fecha de la hoja: serie de Excel (46023 → 2026-01-01), d/m/Y ("15/03/2026") o cualquier texto que
     * entienda Carbon ("2026-03-15"); siempre a las 00:00. Vacía = null.
     */
    private static function date(mixed $value): ?CarbonImmutable
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        if (is_numeric($value)) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
        }

        $text = trim((string) $value);

        return str_contains($text, '/') ? CarbonImmutable::createFromFormat('d/m/Y', $text)?->startOfDay() : CarbonImmutable::parse($text)->startOfDay();
    }
}

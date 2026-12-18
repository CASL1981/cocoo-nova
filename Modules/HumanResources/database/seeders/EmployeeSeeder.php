<?php

declare(strict_types=1);

namespace Modules\HumanResources\Database\Seeders;

use App\Models\User;
use Database\Seeders\DatabaseWorkbook;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Actions\SaveEmployee;
use Modules\HumanResources\App\Imports\EmployeeImporter;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use RuntimeException;

/**
 * Carga inicial de empleados (decisión del 2026-12-15):
 *
 * 1. Hoja hr_employees de DB.xlsx (si existe; se arma desde doc/hr-empleados-depurado.xlsx): cada fila con las
 *    reglas de EmployeeImporter. Clave = identificación (la existente se actualiza). Una fila inválida se informa
 *    por consola y se omite (el histórico del sistema anterior trae datos incompletos).
 * 2. Usuarios con cargo en la hoja users (columna position) sin empleado: se les crea un empleado básico con ese
 *    cargo, para que conserven el cargo en firmas, verificadores y gestores (el cargo ya no está en users).
 *
 * Todo usuario es un empleado (2026-12-16): el empleado manda en nombres, correo, sede y proceso (el del cargo) de su
 * usuario. Para no cambiar el correo con el que ya ingresan, la fila de un empleado que ya es usuario toma el correo
 * del usuario como correo institucional (el de la fila queda como personal). Si el proceso del cargo no es el que traía la hoja users, se avisa por consola.
 *
 * Corre después de UserSeeder y PositionSeeder. Idempotente.
 */
final class EmployeeSeeder extends Seeder
{
    public const SHEET = 'hr_employees';

    public function run(): void
    {
        $this->call(HrCatalogSeeder::class);

        $loaded = $this->loadSheet();
        $linked = $this->ensureUsersHavePosition();

        foreach (User::query()->whereDoesntHave('employee')->pluck('email') as $email) {
            $this->command?->warn("Usuario {$email} sin empleado: agrégalo a la hoja ".self::SHEET.' o ponle cargo en la hoja users.');
        }

        $this->command?->info("{$loaded} empleados cargados de la hoja ".self::SHEET.", {$linked} empleados básicos de usuarios con cargo.");
    }

    /** Filas de la hoja hr_employees; 0 si DB.xlsx no tiene la hoja. */
    private function loadSheet(): int
    {
        try {
            $rows = DatabaseWorkbook::rows(self::SHEET);
        } catch (RuntimeException|ReaderException $e) {
            $this->command?->warn('Empleados: '.$e->getMessage());

            return 0;
        }

        $importer = new EmployeeImporter;
        $count = 0;

        foreach ($rows as $line => $row) {
            $row = $importer->prepare(array_intersect_key($row, $importer->columns()));
            // Quien ya es usuario conserva su correo de ingreso: queda como correo institucional (el de la fila es el personal).
            $loginEmail = User::query()->where('identification', (string) ($row['identification'] ?? ''))->value('email');

            if ($loginEmail !== null && mb_strtolower((string) ($row['email'] ?? '')) !== mb_strtolower($loginEmail)) {
                $row['institutional_email'] = $loginEmail;
            }
            $validator = Validator::make($row, $importer->rules(), [], $importer->columns());

            if ($validator->fails()) {
                $this->command?->warn(self::SHEET.", fila {$line}: ".$validator->errors()->first());

                continue;
            }

            $existing = Employee::withTrashed()->where('identification', (string) $row['identification'])->first();

            try {
                $importer->save($validator->validated(), $existing);
                $count++;
            } catch (ValidationException $e) {
                $this->command?->warn(self::SHEET.", fila {$line}: ".collect($e->errors())->flatten()->first());
            }
        }

        return $count;
    }

    /** Empleado básico para cada usuario de la hoja users con cargo y sin empleado. */
    private function ensureUsersHavePosition(): int
    {
        if (! DatabaseWorkbook::exists()) {
            return 0;
        }

        $positions = HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->pluck('id', 'name');
        $save = new SaveEmployee;
        $count = 0;

        foreach (DatabaseWorkbook::rows('users') as $row) {
            $position = (string) ($row['position'] ?? '');
            $user = $position === '' ? null : User::query()->where('email', mb_strtolower((string) $row['email']))->whereDoesntHave('employee')->first();

            if ($user === null || ! $positions->has($position)) {
                continue;
            }

            $processBefore = $user->process_id;
            $save->ensureForUser($user, (int) $positions[$position]);
            $count++;

            if ($user->refresh()->process_id !== $processBefore) {
                $this->command?->warn("Usuario {$user->email}: su proceso ahora es el de su cargo \"{$position}\" (antes era otro en la hoja users).");
            }
        }

        return $count;
    }
}

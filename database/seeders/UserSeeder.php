<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;
use RuntimeException;

/**
 * Usuarios desde la hoja "users" de database/DB.xlsx (antes en el código, del sistema anterior de
 * requisiciones). Columnas: identification, name, lastname, email, process (nombre del proceso), role
 * (nombre del rol, vacío = sin rol), position (nombre del cargo de Talento Humano → Cargos: aquí solo se valida;
 * EmployeeSeeder lo asigna al empleado del usuario), service_point_code (código de la sede), can_request_supplies (Sí/No) y status (Activo/Inactivo).
 *
 * Todos inician con la clave "password" y deben cambiarla en el primer ingreso. Es idempotente:
 * actualiza por correo y nunca cambia la clave de un usuario existente.
 *
 * Valores por defecto: can_request_supplies vacío o sin columna = Sí; status vacío o sin columna = Activo (cualquier texto
 * distinto de "Inactivo" deja al usuario Activo). Nombre y apellido se guardan en MAYÚSCULA y el correo
 * en minúscula. Un usuario eliminado lógicamente se actualiza pero sigue eliminado.
 *
 * Una fila con correo inválido o con rol, proceso, sede o cargo inexistente detiene toda la siembra
 * con RuntimeException indicando la fila (su número real en Excel, clave de DatabaseWorkbook::rows()).
 */
final class UserSeeder extends Seeder
{
    /** Hoja de DB.xlsx que alimenta la tabla users. */
    public const SHEET = 'users';

    /** Requiere roles, sedes, procesos y cargos (PositionSeeder) ya sembrados. */
    public function run(): void
    {
        $roles = Role::pluck('id', 'name');
        $servicePoints = ServicePointSeeder::seeded()->pluck('id', 'code');
        $processes = ProcessSeeder::seeded()->pluck('id', 'name');
        $positions = HrCharacteristicOption::query()
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->pluck('id', 'name');
        // Se calcula una vez (bcrypt es lento a propósito) y se reutiliza para todos los usuarios nuevos.
        $password = Hash::make('password');
        $count = 0;

        foreach (DatabaseWorkbook::rows(self::SHEET) as $index => $row) {
            $line = $index;
            $email = mb_strtolower((string) $row['email']);
            $roleName = filled($row['role'] ?? null) ? (string) $row['role'] : null;
            $process = filled($row['process'] ?? null) ? (string) $row['process'] : null;
            $servicePoint = (string) ($row['service_point_code'] ?? '');
            $position = filled($row['position'] ?? null) ? (string) $row['position'] : null;

            match (true) {
                ! filter_var($email, FILTER_VALIDATE_EMAIL) => throw new RuntimeException("users, fila {$line}: correo no válido."),
                $roleName !== null && ! $roles->has($roleName) => throw new RuntimeException("users, fila {$line}: no existe el rol \"{$roleName}\"."),
                $process !== null && ! $processes->has($process) => throw new RuntimeException("users, fila {$line}: no existe el proceso \"{$process}\"."),
                ! $servicePoints->has($servicePoint) => throw new RuntimeException("users, fila {$line}: no existe la sede \"{$servicePoint}\"."),
                $position !== null && ! $positions->has($position) => throw new RuntimeException("users, fila {$line}: no existe el cargo \"{$position}\" (Talento Humano → Cargos)."),
                default => null,
            };

            // El correo es la llave: incluye eliminados para no chocar con el índice único.
            $user = User::withTrashed()->firstOrNew(['email' => $email]);

            $user->fill([
                'identification' => (string) $row['identification'],
                'name' => mb_strtoupper((string) $row['name']),
                'lastname' => mb_strtoupper((string) $row['lastname']),
                'process_id' => $process !== null ? $processes[$process] : null,
                'can_request_supplies' => self::yes($row['can_request_supplies'] ?? 'Sí'),
                'status' => mb_strtolower((string) ($row['status'] ?? 'Activo')) === 'inactivo' ? UserStatus::Inactive : UserStatus::Active,
                'role_id' => $roleName !== null ? $roles[$roleName] : null,
                'service_point_id' => $servicePoints[$servicePoint],
            ]);

            // Solo al crear: no se pisa la clave que el usuario ya cambió.
            if (! $user->exists) {
                $user->password = $password;
                $user->must_change_password = true;
                $user->forceFill(['email_verified_at' => now()]);
            }

            $user->save();

            // El seeder corre sin eventos de modelo, así que el UserObserver no sincroniza Spatie.
            $user->syncRoles($roleName !== null ? [$roleName] : []);
            $count++;
        }

        $this->command->info("Usuarios cargados desde DB.xlsx: {$count}.");
    }

    /**
     * "Sí", "si", 1 o TRUE (celda booleana de Excel) = true; cualquier otro texto ("No") = false.
     * Una celda vacía llega como null y run() la reemplaza por 'Sí' antes de llamar aquí.
     */
    private static function yes(mixed $value): bool
    {
        return in_array(mb_strtolower(trim((string) $value)), ['sí', 'si', '1', 'true'], true);
    }
}

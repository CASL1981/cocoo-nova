<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Actions;

use App\Enums\IdentityDocumentType;
use App\Enums\Status;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\HumanResources\App\Exceptions\UserTransferRequired;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\HrCharacteristic;
use Modules\HumanResources\App\Models\HrCharacteristicOption;

/**
 * Punto único de escritura de los empleados (Talento Humano): pantalla, importación y carga inicial.
 *
 * Reglas:
 * - Identificación y correo únicos entre empleados, incluidos los eliminados (RN-01).
 * - El cargo es una opción de la característica Cargos (activa, o la que ya tenía el empleado).
 * - Nombres y apellidos en MAYÚSCULA y correo en minúscula, como en Usuarios.
 * - Enlace con el usuario: un empleado nuevo sin usuario se enlaza solo con el usuario de su misma identificación
 *   que aún no tenga empleado (de él sale el cargo del usuario, decisión del 2026-12-15).
 * - Un empleado nuevo nace Activo; el estado cambia con activar/inactivar.
 * - Todo usuario es un empleado (2026-12-16): al guardar, SyncEmployeeUser copia en el usuario enlazado identificación,
 *   nombres, correo, sede y proceso del cargo; userChanges() dice qué cambió para avisarlo en pantalla. Por eso el
 *   correo de un empleado con usuario no puede ser el de otro usuario.
 * - Correo institucional (2026-12-16): opcional; si existe es el correo de ingreso. Único entre empleados activos. Si
 *   es el usuario de un empleado retirado, el usuario pasa al empleado con confirmación ($confirmTransfer, ver
 *   EmployeeUserAccount); sin confirmar lanza UserTransferRequired.
 */
final class SaveEmployee
{
    /** @var list<string> campos del usuario que cambió el último execute() */
    private array $userChanges = [];

    public function __construct(
        private readonly SyncEmployeeUser $sync = new SyncEmployeeUser,
        private readonly EmployeeUserAccount $account = new EmployeeUserAccount,
    ) {}

    /**
     * Crea o actualiza un empleado.
     *
     * @param  array<string, mixed>  $data  atributos validados del formulario o de la fila importada
     * @param  ?Employee  $employee  empleado a editar; null = crear uno nuevo
     * @param  bool  $confirmTransfer  el usuario confirmó traspasar el usuario del correo institucional
     *
     * @throws ValidationException si la identificación o el correo ya existen o el cargo no es válido
     * @throws UserTransferRequired si el correo institucional es de un retirado y no se confirmó el traspaso
     */
    public function execute(array $data, ?Employee $employee = null, bool $confirmTransfer = false): Employee
    {
        $data = $this->normalize($data);

        $this->ensureUnique('identification', (string) ($data['identification'] ?? $employee?->identification), $employee,
            'Ya existe un empleado con esta identificación (puede estar eliminado).');
        $this->ensureUnique('email', (string) ($data['email'] ?? $employee?->email), $employee,
            'Ya existe un empleado con este correo (puede estar eliminado).');

        if (array_key_exists('position_id', $data)) {
            $this->ensurePosition((int) $data['position_id'], $employee?->position_id);
        }

        if (array_key_exists('institutional_email', $data)) {
            $this->ensureInstitutionalEmailFree($data['institutional_email'], $employee);
        }

        return DB::transaction(function () use ($data, $employee, $confirmTransfer): Employee {
            $employee ??= new Employee(['status' => Status::Active]);
            $linkUserId = $data['user_id'] ?? null;
            unset($data['user_id']);
            $employee->fill($data);

            $transfer = $this->account->transferCandidate($employee, $employee->institutional_email, $linkUserId === null ? null : (int) $linkUserId);

            if ($transfer !== null && ! $confirmTransfer) {
                $this->account->requireConfirmation($employee, $transfer);
            }

            $employee->save();

            if ($transfer !== null) {
                $this->account->transfer($employee, $transfer);
            } elseif ($employee->user_id === null && ($userId = $linkUserId ?? $this->unlinkedUserId((string) $employee->identification)) !== null) {
                $this->account->link($employee, User::query()->whereKey($userId)->firstOrFail());
            }

            $this->ensureUserFieldsAvailable($employee);
            $this->userChanges = $this->sync->execute($employee);

            return $employee;
        });
    }

    /**
     * Campos del usuario del sistema que cambió el último guardado (para el aviso de la pantalla).
     *
     * @return list<string>
     */
    public function userChanges(): array
    {
        return $this->userChanges;
    }

    /**
     * Empleado básico de un usuario (identificación, nombres, correo, cargo y sede del usuario). Lo usa la carga
     * inicial para que los usuarios conserven su cargo antes de cargar la hoja de vida completa; si ya existe un
     * empleado con esa identificación, solo lo enlaza y le asigna el cargo.
     */
    public function ensureForUser(User $user, int $positionId): Employee
    {
        $existing = Employee::withTrashed()->where('identification', $user->identification)->first();

        if ($existing !== null) {
            $existing->forceFill(['position_id' => $positionId])->save();

            if ($existing->user_id === null) {
                $this->account->link($existing, $user);
            }

            $this->sync->execute($existing);

            return $existing;
        }

        // Los usuarios cargados ingresan con correo de la empresa: queda como institucional y, mientras Talento Humano
        // registra el personal, también como correo personal.
        return $this->execute([
            'user_id' => $user->id, 'document_type' => IdentityDocumentType::CitizenshipCard->value,
            'identification' => $user->identification, 'first_name' => $user->name, 'last_name' => $user->lastname,
            'email' => $user->email, 'institutional_email' => $user->email, 'position_id' => $positionId,
            'service_point_id' => $user->service_point_id,
        ]);
    }

    /**
     * Mayúsculas en nombres, minúscula en el correo, identificación sin espacios ni puntos y textos vacíos como null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        foreach (['first_name', 'last_name'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim((string) $data[$field])));
            }
        }

        foreach (['email', 'institutional_email'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = mb_strtolower(trim((string) $data[$field]));
            }
        }

        if (isset($data['identification'])) {
            $data['identification'] = mb_strtoupper((string) preg_replace('/[\s.]+/u', '', (string) $data['identification']));
        }

        return array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value, $data);
    }

    /**
     * El valor no lo tiene otro empleado (sin distinguir mayúsculas e incluidos los eliminados).
     *
     * @param  'identification'|'email'  $field
     *
     * @throws ValidationException
     */
    private function ensureUnique(string $field, string $value, ?Employee $employee, string $message): void
    {
        $exists = Employee::withTrashed()
            ->whereRaw("LOWER({$field}) = ?", [mb_strtolower($value)])
            ->when($employee, fn ($query) => $query->whereKeyNot($employee?->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * El cargo es una opción activa de la característica Cargos, o el que el empleado ya tenía.
     *
     * @throws ValidationException
     */
    private function ensurePosition(int $positionId, ?int $current): void
    {
        $valid = $positionId === $current || HrCharacteristicOption::query()
            ->whereKey($positionId)
            ->where('status', Status::Active)
            ->whereHas('characteristic', fn ($query) => $query->where('code', HrCharacteristic::POSITIONS_CODE))
            ->exists();

        if (! $valid) {
            throw ValidationException::withMessages(['position_id' => 'Elige un cargo activo de Talento Humano → Cargos.']);
        }
    }

    /**
     * El correo institucional no lo tiene otro empleado activo (el retirado lo conserva como historial).
     *
     * @throws ValidationException
     */
    private function ensureInstitutionalEmailFree(mixed $email, ?Employee $employee): void
    {
        $taken = Employee::activeWithInstitutionalEmail(is_string($email) ? $email : null, $employee?->id);

        if ($taken !== null) {
            throw ValidationException::withMessages(['institutional_email' => "El correo institucional ya es de {$taken->fullName()}, que sigue activo."]);
        }
    }

    /**
     * El usuario enlazado recibirá identificación y correo del empleado: no pueden ser los de otro usuario
     * (únicos en users, incluidos eliminados).
     *
     * @throws ValidationException
     */
    private function ensureUserFieldsAvailable(Employee $employee): void
    {
        if ($employee->user_id === null) {
            return;
        }

        $checks = [
            'email' => [$employee->loginEmail(), 'Otro usuario del sistema ya ingresa con este correo.', $employee->institutional_email ? 'institutional_email' : 'email'],
            'identification' => [$employee->identification, 'Otro usuario del sistema ya tiene esta identificación.', 'identification'],
        ];

        foreach ($checks as $column => [$value, $message, $field]) {
            $taken = User::withTrashed()->whereKeyNot($employee->user_id)
                ->whereRaw('LOWER('.$column.') = ?', [mb_strtolower($value)])->exists();

            if ($taken) {
                throw ValidationException::withMessages([$field => $message]);
            }
        }
    }

    /** Usuario con esa identificación que aún no tiene empleado; null si no hay. */
    private function unlinkedUserId(string $identification): ?int
    {
        $id = User::query()->where('identification', $identification)->whereDoesntHave('employee')->value('id');

        return $id === null ? null : (int) $id;
    }
}

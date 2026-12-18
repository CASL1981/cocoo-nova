<?php

namespace App\Livewire\Forms;

use App\Enums\UserStatus;
use App\Livewire\Concerns\SanitizesPayload;
use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Modules\HumanResources\App\Actions\SyncEmployeeUser;
use Modules\HumanResources\App\Models\Employee;
use Modules\HumanResources\App\Models\UserAssignment;

/**
 * Formulario de usuarios (UserFormModal). Todo usuario es un empleado (decisión del 2026-12-16): al crear se digita la
 * identificación y se cargan del empleado nombres, correo de ingreso, cargo, proceso (el del cargo) y sede, que aquí
 * son de solo lectura y se cambian en Talento Humano → Empleados. Este formulario solo administra el rol, el estado de
 * acceso y la solicitud de suministros.
 *
 * Por defecto el usuario nace Activo y sin permiso de hacer requisiciones. La contraseña no se valida ni se guarda
 * desde aquí: al crear, SaveUser asigna una temporal y obliga a cambiarla en el primer ingreso.
 */
class UserForm extends Form
{
    use SanitizesPayload;

    // Usuario en edición; null al crear.
    public ?User $user = null;

    // Identificación del empleado: con ella se busca el empleado al crear; al editar no cambia.
    public string $identification = '';

    // Habilita al usuario para hacer requisiciones de aseo, papelería y cafetería ('1' o '0').
    public string $can_request_supplies = '0';

    public string $status = 'active';

    // Rol primario (users.role_id); UserObserver lo sincroniza con model_has_roles de Spatie.
    public ?string $role_id = null;

    // La foto de perfil no se maneja aquí: la cambia cada usuario en Mi cuenta → Perfil. Si este formulario
    // la incluyera vacía, editar el usuario le borraría la foto (corregido el 2026-12-10).

    /**
     * Empleado del usuario: al editar, el enlazado; al crear, el de la identificación digitada (o null).
     * Se resuelve siempre en el servidor: el cliente no puede elegir otro empleado.
     */
    public function employee(): ?Employee
    {
        if ($this->user !== null) {
            return $this->user->loadMissing('employee.position.process', 'employee.servicePoint')->employee;
        }

        $identification = trim($this->identification);

        return $identification === '' ? null : Employee::query()
            ->with(['position.process', 'servicePoint', 'user:id,email'])
            ->where('identification', $identification)->first();
    }

    /**
     * Por qué no se puede crear el usuario con la identificación digitada; null si se puede (o si aún no hay
     * identificación). Ej.: "No existe un empleado con esta identificación: regístralo primero en Talento Humano → Empleados."
     */
    public function employeeProblem(): ?string
    {
        if ($this->user !== null || trim($this->identification) === '') {
            return null;
        }

        $employee = $this->employee();

        return match (true) {
            $employee === null => 'No existe un empleado con esta identificación: regístralo primero en Talento Humano → Empleados.',
            ! $employee->isActive() => 'El empleado está inactivo (retirado): no se le puede crear un usuario.',
            $employee->user_id !== null => 'El empleado ya tiene el usuario '.($employee->user->email ?? 'eliminado').'.',
            User::withTrashed()->where('email', $employee->loginEmail())->exists() => "El correo de ingreso {$employee->loginEmail()} ya es de otro usuario. "
                .'Si era de un empleado retirado, asígnalo como correo institucional en el empleado y confirma el traspaso.',
            default => null,
        };
    }

    /**
     * Datos de solo lectura que se muestran (y se copian al usuario): los del empleado o, en un usuario antiguo sin
     * empleado enlazado, los que ya tiene guardados.
     *
     * @return array{name: ?string, lastname: ?string, email: ?string, position: ?string, process: ?string, service_point: ?string}
     */
    public function employeeData(): array
    {
        $employee = $this->employee();

        if ($employee !== null && $this->employeeProblem() === null) {
            return [
                'name' => $employee->first_name, 'lastname' => $employee->last_name, 'email' => $employee->loginEmail(),
                'position' => $employee->position?->name, 'process' => $employee->position?->process?->name,
                'service_point' => $employee->servicePoint?->name,
            ];
        }

        $this->user?->loadMissing('process:id,name', 'servicePoint:id,name');

        return [
            'name' => $this->user?->name, 'lastname' => $this->user?->lastname, 'email' => $this->user?->email,
            'position' => null, 'process' => $this->user?->process?->name, 'service_point' => $this->user?->servicePoint?->name,
        ];
    }

    /**
     * Titulares anteriores del usuario (cuando pasó de un empleado retirado a su reemplazo por el correo institucional),
     * del más reciente al más antiguo. Ej.: [['name' => 'ANA RUIZ', 'period' => '01/02/2025 – 15/12/2026']].
     *
     * @return list<array{name: string, period: string}>
     */
    public function previousHolders(): array
    {
        if ($this->user === null) {
            return [];
        }

        return array_values(UserAssignment::query()->with('employee:id,first_name,last_name')
            ->where('user_id', $this->user->id)->whereNotNull('ended_at')->latest('started_at')->get()
            ->map(fn (UserAssignment $assignment): array => [
                'name' => (string) $assignment->employee?->fullName(),
                'period' => $assignment->started_at->format('d/m/Y').' – '.$assignment->ended_at?->format('d/m/Y'),
            ])->all());
    }

    /**
     * Reglas: al crear, la identificación debe ser de un empleado activo sin usuario; rol obligatorio; un usuario no
     * se activa si su empleado está retirado. Proceso y sede (exigidos para solicitar suministros) los trae el empleado.
     *
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        // Normaliza antes de validar: un <select> vacío llega como '', no como null
        $this->role_id = $this->role_id === '' ? null : $this->role_id;

        return [
            'identification' => ['required', 'string', 'max:15', function (string $attribute, mixed $value, Closure $fail): void {
                if (($problem = $this->employeeProblem()) !== null) {
                    $fail($problem);
                }
            }],
            // Quien solicita suministros necesita proceso (define quién aprueba) y sede (su C.U.): los trae el empleado.
            'can_request_supplies' => ['required', 'boolean', function (string $attribute, mixed $value, Closure $fail): void {
                $data = $this->employeeData();

                if ((string) $value === '1' && $this->employeeProblem() === null && ($data['process'] === null || $data['service_point'] === null)) {
                    $fail('Para solicitar suministros el usuario necesita proceso (el de su cargo) y sede: complétalos en el empleado.');
                }
            }],
            'status' => ['required', Rule::enum(UserStatus::class), function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === UserStatus::Active->value && $this->employee()?->isActive() === false) {
                    $fail('El empleado está inactivo (retirado): el usuario no se puede activar.');
                }
            }],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')],
        ];
    }

    /** Carga el usuario para editar. */
    public function setUser(User $user): void
    {
        $this->user = $user;
        $this->identification = (string) $user->identification;
        $this->role_id = $user->role_id === null ? null : (string) $user->role_id;
        $this->status = $user->status->value;
        $this->can_request_supplies = $user->can_request_supplies ? '1' : '0';
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['identification' => 'identificación', 'role_id' => 'rol', 'status' => 'estado'];
    }

    /**
     * Datos para SaveUser: rol, estado y suministros, más los del empleado (identificación, nombres, correo, proceso
     * del cargo y sede) con SyncEmployeeUser::valuesFor(). Un usuario antiguo sin empleado conserva los suyos.
     *
     * @return array<string, mixed> nunca incluye password
     */
    public function payload(): array
    {
        $data = $this->sanitize($this->validate());
        unset($data['identification']);
        $employee = $this->employee();

        return $employee === null ? $data : [...$data, ...SyncEmployeeUser::valuesFor($employee)];
    }
}

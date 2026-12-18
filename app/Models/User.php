<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\HumanResources\App\Models\Employee;
use Spatie\Permission\Traits\HasRoles;

/**
 * Usuario de la aplicación (tabla `users`, pantalla Usuarios, permiso `users-*`). Autenticación con Fortify
 * (contraseña, 2FA y passkeys); solo el estado Activo entra (middleware ensure.active).
 *
 * - Rol: users.role_id es el rol primario que muestra la interfaz; UserObserver lo sincroniza con
 *   model_has_roles de Spatie, que es lo que deciden los permisos.
 * - Sede (service_point_id): limita lo que ve y hace en Farmacia, salvo Oficina Principal (worksAtHeadquarters()).
 * - Proceso (process_id): define quién revisa sus requisiciones. El cargo NO está en el usuario: es el de su
 *   empleado de Talento Humano (employee(), positionName()) y se copia en las firmas electrónicas.
 * - can_request_supplies: puede hacer requisiciones (no es permiso de rol).
 * - dashboard_shortcuts: claves de MenuCatalog elegidas en Mi cuenta → Accesos directos; null = las por
 *   defecto (DashboardShortcuts::DEFAULT_KEYS).
 * - mail_opt_outs: avisos por correo apagados (MailPreferences); null = todos encendidos.
 *
 * @property int $id
 * @property string $name
 * @property string $lastname
 * @property string $identification
 * @property string $email
 * @property UserStatus $status
 * @property int|null $role_id
 * @property int|null $service_point_id
 * @property int|null $process_id
 * @property bool $can_request_supplies
 * @property list<string>|null $dashboard_shortcuts
 * @property list<string>|null $mail_opt_outs
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['identification', 'name', 'lastname', 'process_id', 'can_request_supplies', 'email', 'status', 'role_id', 'service_point_id', 'pending_service_point_id', 'dashboard_shortcuts', 'password', 'profile_photo_path'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    use HasRoles;
    use SoftDeletes;
    use Userstamps;

    /**
     * Conversiones de columnas. password 'hashed': al asignar texto plano se guarda el hash automáticamente.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'must_change_password' => 'boolean',
            'can_request_supplies' => 'boolean',
            'dashboard_shortcuts' => 'array',
            // Solo lo escribe App\Support\MailPreferences (forceFill): no va en $fillable.
            'mail_opt_outs' => 'array',
        ];
    }

    /**
     * Iniciales para el avatar: primera letra del primer nombre y de la última palabra del nombre completo,
     * en mayúscula. Ej.: "Carlos Andrés Sánchez López" → iniciales "CASL" → "CL"; un solo nombre "Ana" → "A".
     */
    public function initials(): string
    {
        $initials = Str::initials($this->fullName(), true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * Nombre y apellidos tal como se registraron, ej. "Carlos Sánchez" (avisos, firmas, listados).
     */
    public function fullName(): string
    {
        return $this->name.' '.$this->lastname;
    }

    /**
     * Búsqueda por nombre, apellido, correo o identificación. El término se parte en palabras y cada palabra
     * debe aparecer en alguna de esas columnas (2026-12-10). Ej.: "Carlos Sánchez" encuentra a quien se llama
     * Carlos y se apellida Sánchez; "carlos 1067" a Carlos con cédula que contiene 1067. `%` y `_` se buscan
     * como texto. Sin término no filtra.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $words = preg_split('/\s+/', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)
                ->orWhere('lastname', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('identification', 'like', $like));
        }

        return $query;
    }

    /**
     * Rol primario del usuario (users.role_id), el que se muestra en la interfaz.
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Proceso (área) al que pertenece el usuario.
     *
     * @return BelongsTo<Process, $this>
     */
    public function process(): BelongsTo
    {
        return $this->belongsTo(Process::class);
    }

    /**
     * Empleado de Talento Humano enlazado al usuario (opcional). De él sale el cargo del usuario (decisión del
     * 2026-12-15: solo el cargo pasó al empleado; proceso y sede siguen en el usuario).
     *
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Id del cargo del usuario (el de su empleado); null sin empleado. Lo usan las reglas por cargo (verificadores
     * del FO-300-01, gestores de requisiciones).
     */
    public function positionId(): ?int
    {
        return $this->loadMissing('employee')->employee?->position_id;
    }

    /**
     * Nombre del cargo para las firmas (el del empleado enlazado); null si no tiene empleado.
     * Incluye cargos eliminados: una firma conserva el cargo que el usuario tenía.
     */
    public function positionName(): ?string
    {
        return $this->loadMissing('employee.position')->employee?->position?->name;
    }

    /**
     * Sede a la que pertenece el usuario.
     *
     * @return BelongsTo<ServicePoint, $this>
     */
    public function servicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class);
    }

    /**
     * Sede preferida para visualizar pendientes de farmacia; null muestra todas. Es preferencia de
     * visualización (Pending::visibleTo()), no seguridad: los permisos los decide la sede real.
     *
     * @return BelongsTo<ServicePoint, $this>
     */
    public function pendingServicePoint(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'pending_service_point_id');
    }

    /**
     * Indica si el usuario pertenece a la Oficina Principal (sede código 1),
     * que gestiona información de todas las sedes.
     * loadMissing: la sede se consulta una sola vez por instancia del usuario (en acciones masivas se reutiliza
     * el mismo actor). Sin sede, o con la sede eliminada (la relación excluye eliminadas), devuelve false.
     * Lo usan las Policies y Forms de Farmacia: Oficina Principal edita pendientes de cualquier sede, elige
     * destinos distintos al propio e importa ítems de varios pendientes.
     */
    public function worksAtHeadquarters(): bool
    {
        return (bool) $this->loadMissing('servicePoint')->servicePoint?->isHeadquarters();
    }
}

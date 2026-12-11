<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Enums\UserStatus;
use Database\Factories\ProcessFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Proceso (área) de la organización: Gerencia, Administrativo, Financiero, Comercial
 * y Logística y Operaciones.
 *
 * Tabla `processes`, pantalla Procesos (permiso `processes-*`). Es transversal (vive en app/) porque lo
 * usan Usuarios (users.process_id), Proveedores (aprobación del FO-300-01 por el director de Administrativo
 * o Comercial y de Gerencia para PEP), el módulo Administrativo (revisión de requisiciones y aprobación
 * de órdenes de compra) y Talento Humano (cada cargo pertenece a un proceso). Quién aprueba se resuelve
 * con isApprover() / approverIds(): el director titular o sus reemplazos vigentes (ProcessSubstitution).
 *
 * @property int $id
 * @property string $name
 * @property int|null $director_id
 * @property Status $status
 */
final class Process extends Model implements HasToggleableStatus
{
    /** @use HasFactory<ProcessFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    /**
     * Gerencia: aprueba la vinculación de los proveedores PEP (cuando CompanySettings la pide en el sistema)
     * y revisa las requisiciones de los directores. Se busca por nombre exacto con named().
     */
    public const GENERAL_MANAGEMENT = 'Gerencia';

    protected $fillable = ['name', 'director_id', 'status'];

    protected function casts(): array
    {
        return [
            'status' => Status::class,
        ];
    }

    /**
     * Director titular del proceso.
     *
     * @return BelongsTo<User, $this>
     */
    public function director(): BelongsTo
    {
        return $this->belongsTo(User::class, 'director_id');
    }

    /**
     * Usuarios que pertenecen al proceso.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Reemplazos registrados para el director del proceso.
     *
     * @return HasMany<ProcessSubstitution, $this>
     */
    public function substitutions(): HasMany
    {
        return $this->hasMany(ProcessSubstitution::class);
    }

    /**
     * Solo procesos con estado Activo.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', Status::Active);
    }

    /**
     * Procesos activos para los selects de los formularios: [id => nombre] en orden alfabético.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        return self::query()->active()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * El usuario aprueba en nombre del proceso: es su director titular o tiene un reemplazo
     * vigente hoy (el titular conserva la aprobación durante el reemplazo). Un reemplazo
     * "Solo requisiciones" cuenta únicamente con $forRequisitions (SubstitutionScope).
     *
     * Ej.: Gerencia tiene director A y un reemplazo permanente B "Solo requisiciones":
     * isApprover(B) = false (proveedores), isApprover(B, true) = true (requisiciones); A siempre true.
     * Un usuario inactivo nunca aprueba (2026-12-10: igual que approverIds() y approverNames()). No revisa el
     * estado del proceso. Hace una consulta salvo que sea el titular.
     */
    public function isApprover(User $user, bool $forRequisitions = false): bool
    {
        if ($user->status !== UserStatus::Active) {
            return false;
        }

        if ($this->director_id === $user->id) {
            return true;
        }

        return $this->substitutions()->activeOn()->covering($forRequisitions)->where('substitute_id', $user->id)->exists();
    }

    /**
     * Ids de quienes aprueban hoy en nombre del proceso (director titular y reemplazos vigentes de
     * ese alcance), solo usuarios activos y sin repetir. Se usa para enviar avisos a los aprobadores.
     * Lista vacía = nadie puede aprobar (ej. aviso "requisición sin aprobador" a Administrativa).
     *
     * @return list<int>
     */
    public function approverIds(bool $forRequisitions = false): array
    {
        $ids = $this->substitutions()->activeOn()->covering($forRequisitions)->pluck('substitute_id')
            ->prepend($this->director_id)->filter()->unique()->all();

        return array_values(User::query()->whereKey($ids)->where('status', UserStatus::Active)->pluck('id')
            ->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * Nombres de quienes pueden aprobar hoy en nombre del proceso: el director titular y los
     * reemplazos vigentes. Vacío significa que nadie puede firmar hasta configurarlo en Procesos.
     * Solo usuarios activos, como approverIds() (2026-12-10): un director inactivo no se muestra como
     * aprobador, porque no puede firmar. Orden: titular primero.
     *
     * @return list<string>
     */
    public function approverNames(bool $forRequisitions = false): array
    {
        $this->loadMissing('director');

        $substitutes = $this->substitutions()->activeOn()->covering($forRequisitions)->with('substitute')->get()
            ->map(fn (ProcessSubstitution $substitution): ?User => $substitution->substitute);

        return array_values(collect([$this->director])->merge($substitutes)
            ->filter(fn (?User $user): bool => $user?->status === UserStatus::Active)
            ->map(fn (User $user): string => $user->fullName())
            ->unique()->all());
    }

    /** Proceso activo por nombre exacto (ej. Gerencia), o null si no existe o está inactivo. */
    public static function named(string $name): ?self
    {
        return self::query()->active()->where('name', $name)->first();
    }

    /**
     * Dónde se usa el proceso (columna que lo referencia por id). Cuentan también los registros eliminados
     * lógicamente. Las tablas de los módulos se revisan solo si existen (módulo instalado).
     */
    private const USAGES = [
        ['users', 'process_id', 'tiene usuarios asignados'],
        ['process_substitutions', 'process_id', 'tiene reemplazos de director'],
        ['hr_characteristic_options', 'process_id', 'tiene cargos de Talento Humano'],
        ['administrative_requisitions', 'process_id', 'tiene requisiciones'],
        ['administrative_requisitions', 'review_process_id', 'revisa requisiciones'],
        ['administrative_review_extensions', 'review_process_id', 'tiene prórrogas de revisión'],
    ];

    /**
     * Procesos que el sistema busca por su nombre (Process::named()): Gerencia (aprobación PEP y revisión de
     * requisiciones de directores) y los que aprueban proveedores y órdenes de compra.
     *
     * @return list<string>
     */
    public static function reservedNames(): array
    {
        return [self::GENERAL_MANAGEMENT, ...array_map(fn (ProviderScope $scope): string => $scope->processName(), ProviderScope::cases())];
    }

    /**
     * Motivo por el que el proceso no se puede eliminar, o null si no está en uso (decisión del 2026-12-10).
     * Ej.: proceso con cargos → "El proceso tiene cargos de Talento Humano: inactívalo en lugar de eliminarlo."
     */
    public function usageReason(): ?string
    {
        if (in_array($this->name, self::reservedNames(), true)) {
            return "El proceso {$this->name} lo usa el sistema por su nombre (aprobaciones): no se elimina.";
        }

        foreach (self::USAGES as [$table, $column, $reason]) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $this->id)->exists()) {
                return "El proceso {$reason}: inactívalo en lugar de eliminarlo.";
            }
        }

        return null;
    }

    /** Activo ↔ Inactivo (botón de estado del listado de Procesos). */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }
}

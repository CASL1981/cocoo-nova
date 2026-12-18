<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\GeographicLevel;
use App\Enums\Status;
use Database\Factories\GeographicLocationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rules\Exists;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Ubicación geográfica (país, departamento o ciudad) en una sola tabla jerárquica `geographic_locations`
 * (reemplazó a countries, departments y municipalities). Pantalla: Configuración → Ubicación geográfica
 * (permiso `geographic-locations-*`); escritura en SaveGeographicLocation.
 *
 * Jerarquía por `parent_id`: país (sin padre) → departamento (padre = país) → ciudad (padre = departamento);
 * GeographicLevel::parentLevel() dice qué nivel debe tener el padre. Código único global: ISO alfa-2 para
 * países (CO), DANE para Colombia (23 = Córdoba, 23001 = Montería) e ISO 3166-2 en el exterior.
 *
 * La mantienen los usuarios. Una ubicación inactiva no se ofrece en los formularios nuevos, pero
 * los registros que ya la usan la siguen mostrando. Si está en uso o tiene hijos no se elimina ni
 * se cambian su código, nivel o padre (structureLockReason()).
 *
 * @property int $id
 * @property GeographicLevel $level
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property int|null $population
 * @property Status $status
 * @property-read GeographicLocation|null $parent
 */
final class GeographicLocation extends Model implements HasToggleableStatus
{
    /** @use HasFactory<GeographicLocationFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Código ISO alfa-2 de Colombia: país por defecto del FO-300-01 (colombiaId()). */
    public const COLOMBIA_CODE = 'CO';

    /** Columnas de proveedores y empleados que apuntan a esta tabla, por tabla (las revisa isInUse()). */
    private const REFERENCES = [
        'providers' => ['municipality_id'],
        'provider_versions' => ['country_id', 'department_id', 'municipality_id', 'nationality_country_id', 'birth_department_id', 'birth_municipality_id'],
        'hr_employees' => ['expedition_municipality_id', 'residence_municipality_id', 'birth_municipality_id'],
        'hr_work_experiences' => ['municipality_id'],
        'hr_contracts' => ['work_municipality_id'],
    ];

    protected $fillable = ['level', 'parent_id', 'code', 'name', 'population', 'status'];

    protected function casts(): array
    {
        return [
            'level' => GeographicLevel::class,
            'status' => Status::class,
            'population' => 'integer',
        ];
    }

    /** @return BelongsTo<GeographicLocation, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<GeographicLocation, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** Activa ↔ Inactiva. No afecta a las hijas: una ciudad activa puede quedar bajo un departamento inactivo. */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /**
     * Búsqueda libre por código o nombre, propio o de su padre (contiene el término).
     * Ej.: "córdoba" encuentra el departamento y todas sus ciudades. El padre se busca aunque esté eliminado.
     *
     * @param  Builder<GeographicLocation>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->where('code', 'like', "%{$term}%")
            ->orWhere('name', 'like', "%{$term}%")
            ->orWhereHas('parent', fn (Builder $parent) => $parent->withoutGlobalScope(SoftDeletingScope::class)->where('name', 'like', "%{$term}%")));
    }

    /** Ruta legible hacia arriba, ej. "Córdoba · Colombia" para Montería. */
    public function parentPath(): string
    {
        $names = [];
        $node = $this;

        // Se detiene en el país (sin padre). Recorre la relación parent nivel por nivel: el llamador debe
        // cargarla antes con with('parent.parent') (la carga diferida está prohibida fuera de producción).
        while ($node->parent_id !== null && ($node = $node->parent) !== null) {
            $names[] = $node->name;
        }

        return implode(' · ', $names);
    }

    /**
     * Opciones activas [id => nombre] de todo un nivel (ej. países) para los selects.
     * $selectedId conserva la opción ya guardada aunque se haya inactivado. Orden alfabético por nombre.
     * Ej.: options(GeographicLevel::Country) = [1 => 'Colombia', 2 => 'Ecuador', ...].
     *
     * @return array<int, string>
     */
    public static function options(GeographicLevel $level, int|string|null $selectedId = null): array
    {
        return self::optionsQuery($level, $selectedId)->pluck('name', 'id')->all();
    }

    /**
     * Opciones activas [id => nombre] hijas de $parentId (ej. ciudades de un departamento);
     * vacío mientras no se elija el padre (null o ''). $selectedId funciona igual que en options().
     *
     * @return array<int, string>
     */
    public static function childOptions(GeographicLevel $level, int|string|null $parentId, int|string|null $selectedId = null): array
    {
        if ($parentId === null || $parentId === '') {
            return [];
        }

        return self::optionsQuery($level, $selectedId)->where('parent_id', (int) $parentId)->pluck('name', 'id')->all();
    }

    /**
     * Consulta común de options()/childOptions(): nivel pedido, no eliminadas, (activas OR id = $selectedId).
     *
     * @return Builder<GeographicLocation>
     */
    private static function optionsQuery(GeographicLevel $level, int|string|null $selectedId): Builder
    {
        return self::query()
            ->where('level', $level)
            ->where(fn (Builder $query) => $query->where('status', Status::Active)
                ->when($selectedId !== null && $selectedId !== '', fn (Builder $inner) => $inner->orWhere('id', (int) $selectedId)))
            ->orderBy('name');
    }

    /** Id del país Colombia (código CO), país por defecto del FO-300-01; null si aún no está cargado. */
    public static function colombiaId(): ?int
    {
        $id = self::query()->where('level', GeographicLevel::Country)->where('code', self::COLOMBIA_CODE)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Regla "existe y es del nivel indicado" (opcionalmente hija de $parentId), sin eliminadas.
     * No exige que esté activa (para no rechazar la ya guardada que se inactivó). Con $withParent y
     * $parentId vacío compara parent_id = 0, es decir, rechaza: una ciudad sin departamento no es válida.
     */
    public static function existsRule(GeographicLevel $level, int|string|null $parentId = null, bool $withParent = false): Exists
    {
        $rule = (new Exists(self::class, 'id'))->where('level', $level->value)->whereNull('deleted_at');

        return $withParent ? $rule->where('parent_id', (int) $parentId) : $rule;
    }

    /**
     * Algún proveedor (municipio de los básicos) o formato FO-300-01 (país, departamento, municipio,
     * nacionalidad, lugar de nacimiento) la usa. Una consulta por tabla de REFERENCES.
     */
    public function isInUse(): bool
    {
        if (! $this->exists) {
            return false;
        }

        foreach (self::REFERENCES as $table => $columns) {
            $query = $this->getConnection()->table($table)->where(function ($query) use ($columns): void {
                foreach ($columns as $column) {
                    $query->orWhere($column, $this->id);
                }
            });

            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Tiene ubicaciones hijas (incluidas las eliminadas, que siguen apuntando a ella). */
    public function hasChildren(): bool
    {
        return $this->exists && $this->children()->withTrashed()->exists();
    }

    /**
     * Motivo por el que no se pueden cambiar código, nivel ni padre; null si se pueden cambiar.
     * Va al final del mensaje "la ubicación {motivo}". Prioridad: primero el uso en proveedores.
     */
    public function structureLockReason(): ?string
    {
        return match (true) {
            $this->isInUse() => 'ya está en uso en proveedores o empleados',
            $this->hasChildren() => 'tiene ubicaciones que le pertenecen',
            default => null,
        };
    }

    /**
     * Valida que $changes (level, parent_id, code) no modifiquen la estructura de una ubicación
     * bloqueada. Devuelve [campo => mensaje] con los cambios no permitidos; vacío si no cambia nada de
     * eso, si la ubicación es nueva o si no está bloqueada. Ej.: cambiar el código de Montería (usada
     * por un proveedor) → ['code' => 'No se puede cambiar el código: la ubicación ya está en uso en proveedores.'].
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, string>
     */
    public function lockedChanges(array $changes): array
    {
        if (! $this->exists) {
            return [];
        }

        $changed = array_filter([
            'level' => array_key_exists('level', $changes) && $this->level->value !== (string) ($changes['level'] instanceof GeographicLevel ? $changes['level']->value : $changes['level']),
            'parent_id' => array_key_exists('parent_id', $changes) && $this->parent_id !== ($changes['parent_id'] === null ? null : (int) $changes['parent_id']),
            'code' => array_key_exists('code', $changes) && $this->code !== (string) $changes['code'],
        ]);

        if ($changed === [] || ($reason = $this->structureLockReason()) === null) {
            return [];
        }

        $labels = ['level' => 'el nivel', 'parent_id' => 'la ubicación a la que pertenece', 'code' => 'el código'];

        return array_map(fn (string $field) => "No se puede cambiar {$labels[$field]}: la ubicación {$reason}.", array_combine(array_keys($changed), array_keys($changed)));
    }

    /**
     * No se elimina si está en uso o si tiene hijas sin eliminar (activas o inactivas: cuenta el borrado
     * lógico, no el estado). Las hijas ya eliminadas no lo impiden.
     */
    public function isDeletable(): bool
    {
        return ! $this->isInUse() && $this->children()->doesntExist();
    }
}

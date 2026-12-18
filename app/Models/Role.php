<?php

namespace App\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rol de Spatie (tabla `roles`) con el buscador del listado y la relación del rol primario.
 * Roles híbridos: users.role_id es el rol que muestra la interfaz y UserObserver lo sincroniza en
 * model_has_roles, que es lo que Spatie usa para los permisos. Roles iniciales en RoleSeeder::ROLES.
 */
class Role extends SpatieRole
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /** Rol con todos los permisos; es el único que abre Reglas de negocio (Gate view-business-rules). */
    public const ADMINISTRATOR = 'Administrador';

    protected $fillable = ['name', 'guard_name'];

    /**
     * Filtra por nombre que contiene el término; sin término no filtra.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn (Builder $q) => $q->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%");
        }));
    }

    /**
     * Usuarios cuyo rol primario (users.role_id) es este rol.
     *
     * @return HasMany<User, $this>
     */
    public function assignedUsers(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /**
     * Algún usuario, incluso eliminado, tiene este rol como primario (2026-12-10). Un rol así no se elimina:
     * el borrado es definitivo y el usuario eliminado quedaría sin rol al restaurarlo.
     */
    public function hasUsers(): bool
    {
        return User::withTrashed()->where('role_id', $this->id)->exists();
    }
}

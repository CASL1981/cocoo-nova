<?php

namespace App\Models;

use App\Contracts\Duplicable;
use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use App\Models\Concerns\GeneratesCopyValues;
use Database\Factories\CharacteristicFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Lista configurable (tabla `characteristics`, ej. EPS, categorías, tarifas de IVA) cuyas opciones
 * (CharacteristicOption) alimentan los selects de la aplicación. El código (`code`, snake_case) es la
 * llave con la que el código fuente busca cada lista (ej. 'pending_category', 'vat_rates'); por eso se
 * bloquea en cuanto la lista tiene opciones (isCodeLocked()). Pantalla: Configuración → Características
 * (CharacteristicList + CharacteristicOptionList, permiso `characteristics-*`).
 *
 * @property int $id
 * @property string $name
 * @property string $code
 * @property Status $status
 */
class Characteristic extends Model implements Duplicable, HasToggleableStatus
{
    /** @use HasFactory<CharacteristicFactory> */
    use GeneratesCopyValues, HasFactory, SoftDeletes, Userstamps;

    protected $fillable = ['name', 'code', 'status'];

    /**
     * La copia lleva el código con sufijo "_copia" (respeta el formato snake_case)
     * y nace inactiva. Sus opciones no se copian.
     * Ej.: 'eps' → 'eps_copia'; si ya existe (incluso eliminada) → 'eps_copia_2' (ver GeneratesCopyValues).
     * El código se recorta para no pasar de 100 caracteres (largo de la columna).
     */
    public function prepareDuplicate(User $actor): void
    {
        $this->code = $this->uniqueCopyValue('code', 100, '_copia');
        $this->status = Status::Inactive;
    }

    protected function casts(): array
    {
        return ['status' => Status::class];
    }

    /** Alterna Activo ↔ Inactivo (botón Activar / inactivar del listado; permiso characteristics-toggle). */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /** @return HasMany<CharacteristicOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(CharacteristicOption::class);
    }

    /**
     * El código ya no se cambia cuando la característica tiene opciones (incluidas las eliminadas):
     * la aplicación busca sus listas por código (ej. payment_condition) y quedarían vacías.
     * Una característica nueva (sin guardar) nunca está bloqueada. Lo validan CharacteristicForm y
     * SaveCharacteristic.
     */
    public function isCodeLocked(): bool
    {
        return $this->exists && $this->options()->withTrashed()->exists();
    }

    /**
     * Búsqueda única del listado y su exportación: contiene el término en el nombre o en el código.
     * Sin término (null o '') no filtra.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn (Builder $q) => $q->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%");
        }));
    }
}

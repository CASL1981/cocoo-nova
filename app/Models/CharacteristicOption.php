<?php

namespace App\Models;

use App\Contracts\Duplicable;
use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use App\Models\Concerns\GeneratesCopyValues;
use Database\Factories\CharacteristicOptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Opción de una característica (tabla `characteristic_options`); el texto de `name` es el valor que se
 * guarda en los formularios (los consumidores guardan el texto, no el id: renombrar una opción no cambia
 * lo ya registrado). No se crea, edita, elimina ni restaura si su característica está eliminada
 * (CharacteristicOptionPolicy::parentIsActive()).
 *
 * @property int $id
 * @property int $characteristic_id
 * @property string $name
 * @property Status $status
 */
class CharacteristicOption extends Model implements Duplicable, HasToggleableStatus
{
    /** @use HasFactory<CharacteristicOptionFactory> */
    use GeneratesCopyValues, HasFactory, SoftDeletes, Userstamps;

    protected $fillable = ['characteristic_id', 'name', 'status'];

    /**
     * La copia lleva el nombre con sufijo COPIA (único dentro de su característica) y nace inactiva.
     * Ej.: 'SURA' → 'SURA-COPIA'; si ya existe en la misma característica → 'SURA-COPIA-2'.
     * Máximo 150 caracteres (largo de la columna).
     */
    public function prepareDuplicate(User $actor): void
    {
        $characteristicId = $this->characteristic_id;
        $this->name = $this->uniqueCopyValue('name', 150, scope: fn (Builder $query) => $query->where('characteristic_id', $characteristicId));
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

    /** @return BelongsTo<Characteristic, $this> */
    public function characteristic(): BelongsTo
    {
        return $this->belongsTo(Characteristic::class);
    }

    /**
     * Filtra por nombre que contiene el término; sin término no filtra.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn (Builder $q) => $q->where('name', 'like', "%{$term}%"));
    }

    /**
     * Las opciones visibles para un <select>, de la característica identificada por su 'code'.
     * Devuelve [nombre => nombre] (valor y etiqueta iguales, porque se guarda el texto), solo opciones
     * activas y no eliminadas de una característica activa y no eliminada; ej. ['SURA' => 'SURA', 'NUEVA EPS' => 'NUEVA EPS'].
     * Orden de creación (id), que es el orden en que se registraron (ej. tarifas de IVA 0, 5, 19).
     *
     * $keep (2026-12-10): valor ya guardado en el registro que se edita; si su opción se inactivó (o su
     * característica), se agrega al inicio para que el select lo muestre y la validación lo acepte.
     * Ej.: guardado 'COOMEVA' (inactiva) → ['COOMEVA' => 'COOMEVA', 'SURA' => 'SURA', ...].
     *
     * @return Collection<array-key, mixed>
     */
    public static function forCharacteristicCode(string $code, ?string $keep = null): Collection
    {
        $options = static::query()
            ->whereHas('characteristic', fn (Builder $q) => $q->where('code', $code)->where('status', Status::Active))
            ->where('status', Status::Active)
            ->orderBy('id')
            ->pluck('name', 'name');

        return $keep !== null && $keep !== '' && ! $options->has($keep)
            ? collect([$keep => $keep])->union($options)
            : $options;
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use Database\Factories\EconomicActivityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rules\Exists;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Actividad económica CIIU Rev. 4 A.C. (DIAN), mantenida en Configuración → Actividades económicas.
 *
 * Una actividad inactiva no se ofrece en el buscador del FO-300-01, pero los proveedores que ya la
 * tienen la siguen mostrando. Si está en uso no se elimina ni se cambia su código.
 *
 * @property int $id
 * @property string $code
 * @property string $description
 * @property Status $status
 */
final class EconomicActivity extends Model implements HasToggleableStatus
{
    /** @use HasFactory<EconomicActivityFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Código CIIU: cuatro dígitos (incluye los especiales 0010, 0081, 0082 y 0090). */
    public const CODE_REGEX = '/^\d{4}$/';

    /** Columnas de provider_versions que apuntan a esta tabla. */
    private const REFERENCES = ['economic_activity_id', 'employer_economic_activity_id'];

    protected $fillable = ['code', 'description', 'status'];

    protected function casts(): array
    {
        return ['status' => Status::class];
    }

    /** Texto "código - descripción" para buscadores y documentos. */
    public function label(): string
    {
        return "{$this->code} - {$this->description}";
    }

    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /**
     * Búsqueda por código o descripción.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('code', 'like', "{$term}%")->orWhere('description', 'like', "%{$term}%"));
    }

    /**
     * Solo activas, más la ya guardada ($keepId) aunque se haya inactivado.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSelectable(Builder $query, int|string|null $keepId = null): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', Status::Active)
            ->when($keepId !== null && $keepId !== '', fn (Builder $inner) => $inner->orWhere('id', (int) $keepId)));
    }

    /**
     * Regla "existe, no está eliminada y está activa" para los formularios; $keepId admite la ya
     * guardada aunque esté inactiva.
     */
    public static function selectableRule(int|string|null $keepId = null): Exists
    {
        return (new Exists(self::class, 'id'))->whereNull('deleted_at')
            ->where(fn ($query) => $query->where('status', Status::Active->value)
                ->when($keepId !== null && $keepId !== '', fn ($inner) => $inner->orWhere('id', (int) $keepId)));
    }

    /** Algún formato FO-300-01 la usa como CIIU principal o de la empresa donde labora. */
    public function isInUse(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return $this->getConnection()->table('provider_versions')
            ->where(function ($query): void {
                foreach (self::REFERENCES as $column) {
                    $query->orWhere($column, $this->id);
                }
            })
            ->exists();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\Database\Factories\PriceListFactory;

/**
 * Lista de precios de un proveedor administrativo (Administrativo → Listas de precios).
 *
 * Regla: dos listas activas del mismo proveedor no pueden cruzar sus vigencias, así en cada fecha
 * hay una sola lista vigente por proveedor (overlaps()). Se aplica al guardar, activar y restaurar.
 *
 * Tabla administrative_price_lists. Escritura con SavePriceList; duplicar con DuplicatePriceList.
 *
 * @property int $id
 * @property int $provider_id Proveedor con vinculación administrativa activa.
 * @property string $name
 * @property CarbonImmutable $valid_from Primer día de vigencia (incluido).
 * @property CarbonImmutable|null $valid_to Último día de vigencia (incluido); null = sin fin de vigencia.
 * @property Status $status Solo las listas activas cuentan para el precio vigente y para el cruce de vigencias.
 * @property-read Provider|null $provider
 */
final class PriceList extends Model implements HasToggleableStatus
{
    /** @use HasFactory<PriceListFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Mensaje único cuando se intenta modificar precios de una lista no editable (pricesEditable() = false). */
    public const LOCKED_MESSAGE = 'La lista está inactiva o eliminada: actívala o restáurala para modificar sus precios.';

    protected $table = 'administrative_price_lists';

    protected $fillable = ['provider_id', 'name', 'valid_from', 'valid_to', 'status'];

    protected function casts(): array
    {
        return [
            'valid_from' => 'immutable_date',
            'valid_to' => 'immutable_date',
            'status' => Status::class,
        ];
    }

    protected static function newFactory(): PriceListFactory
    {
        return PriceListFactory::new();
    }

    /**
     * Proveedor de la lista (incluye eliminados).
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class)->withTrashed();
    }

    /**
     * Precios de la lista (sin los eliminados).
     *
     * @return HasMany<PriceListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * Alterna Activo ↔ Inactivo y guarda. La Policy impide activar una lista que se cruce con otra activa
     * del mismo proveedor; este método no lo valida.
     */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /**
     * Listas activas y no eliminadas cuya vigencia cubre la fecha: valid_from ≤ fecha y (valid_to vacío o
     * valid_to ≥ fecha). Ej.: lista 01/01/2026 – 31/12/2026 cubre el 31/12/2026 pero no el 01/01/2027.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeValidOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $day = CarbonImmutable::parse($date)->toDateString();

        return $query->where('status', Status::Active)
            ->whereDate('valid_from', '<=', $day)
            ->where(fn (Builder $inner) => $inner->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day));
    }

    /**
     * Otra lista activa (y no eliminada) del mismo proveedor cuya vigencia se cruza con la indicada (o null).
     *
     * Dos rangos [A_desde, A_hasta] y [B_desde, B_hasta] se cruzan si A_desde ≤ B_hasta y B_desde ≤ A_hasta,
     * tratando un "hasta" vacío como infinito. $to vacío o null = la vigencia nueva no tiene fin. $ignoreId excluye
     * la propia lista al editarla. Ej.: existente 01/01–30/06/2026 y nueva desde 01/06/2026 → se cruzan.
     */
    public static function overlapping(int $providerId, CarbonInterface|string $from, CarbonInterface|string|null $to, ?int $ignoreId = null): ?self
    {
        $from = CarbonImmutable::parse($from)->toDateString();
        $to = $to === null || $to === '' ? null : CarbonImmutable::parse($to)->toDateString();

        return self::query()
            ->where('provider_id', $providerId)
            ->where('status', Status::Active)
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            // Se cruzan si cada una empieza antes de que termine la otra (null = sin fin).
            ->where(fn (Builder $query) => $query->whereNull('valid_to')->orWhereDate('valid_to', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->whereDate('valid_from', '<=', $to))
            ->first();
    }

    /** Esta lista, si estuviera activa, se cruzaría con otra activa del mismo proveedor (se usa al activar o restaurar). */
    public function overlaps(): bool
    {
        return self::overlapping($this->provider_id, $this->valid_from, $this->valid_to, $this->id) !== null;
    }

    /**
     * Sus precios se pueden modificar: la lista está activa y no eliminada. Una lista inactiva o
     * eliminada conserva sus precios como quedaron (regla del usuario del 2026-11-18).
     */
    public function pricesEditable(): bool
    {
        return ! $this->trashed() && $this->status === Status::Active;
    }

    /** Vigencia legible (ej. "01/01/2026 – 31/12/2026" o "Desde 01/01/2026"). */
    public function validityLabel(): string
    {
        return $this->valid_to === null
            ? 'Desde '.$this->valid_from->format('d/m/Y')
            : $this->valid_from->format('d/m/Y').' – '.$this->valid_to->format('d/m/Y');
    }

    /**
     * Proveedores elegibles: vinculación administrativa activa, más el ya guardado ($keepId). Misma regla que los
     * artículos (delegada en Article::providerOptions()): id => "NOMBRE · NIT".
     *
     * @return array<int, string>
     */
    public static function providerOptions(?int $keepId = null): array
    {
        return Article::providerOptions($keepId);
    }
}

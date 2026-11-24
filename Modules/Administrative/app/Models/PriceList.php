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
 * @property int $id
 * @property int $provider_id
 * @property string $name
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to
 * @property Status $status
 * @property-read Provider|null $provider
 */
final class PriceList extends Model implements HasToggleableStatus
{
    /** @use HasFactory<PriceListFactory> */
    use HasFactory, SoftDeletes, Userstamps;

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

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class)->withTrashed();
    }

    /** @return HasMany<PriceListItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /**
     * Listas activas y no eliminadas cuya vigencia cubre la fecha.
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
     * Otra lista activa del mismo proveedor cuya vigencia se cruza con la indicada (o null).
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

    /** Esta lista, si estuviera activa, se cruzaría con otra activa del mismo proveedor. */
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
     * Proveedores elegibles: vinculación administrativa activa, más el ya guardado ($keepId).
     *
     * @return array<int, string>
     */
    public static function providerOptions(?int $keepId = null): array
    {
        return Article::providerOptions($keepId);
    }
}

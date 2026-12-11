<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Models;

use App\Contracts\Duplicable;
use App\Contracts\HasToggleableStatus;
use App\Enums\Status;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Pharmacy\Database\Factories\StockOutFactory;

/**
 * Producto agotado reportado mediante circular.
 *
 * Mientras esté activo, las líneas de solicitud con el mismo generic_code
 * se marcan automáticamente como Agotado.
 *
 * Tabla: pharmacy_stock_outs (índice generic_code + status). Escritura en SaveStockOut;
 * la marca de Agotado en los ítems la hace SavePendingItem al guardar cada ítem (no es
 * retroactiva: activar o inactivar un agotado no cambia los ítems ya guardados).
 * Si hay varios agotados activos del mismo genérico, SavePendingItem toma el de mayor id.
 *
 * @property int $id
 * @property string $generic_name
 * @property string $product_name
 * @property string|null $brand
 * @property string|null $classification
 * @property string|null $circular_number
 * @property CarbonImmutable $circular_date
 * @property string $generic_code
 * @property Status $status
 */
final class StockOut extends Model implements Duplicable, HasToggleableStatus
{
    /** @use HasFactory<StockOutFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /**
     * Código de la Characteristic cuyas opciones alimentan el select de "Clasificación".
     * El valor seleccionado se guarda como texto plano en `classification` (no es FK).
     */
    public const CLASSIFICATION_CHARACTERISTIC_CODE = 'stock_out_classification';

    /**
     * Tabla asociada al módulo Pharmacy y al modelo StockOut.
     */
    protected $table = 'pharmacy_stock_outs';

    /**
     * Atributos asignables en bloque (status: Activo/Inactivo del enum Status).
     */
    protected $fillable = [
        'generic_name', 'product_name', 'brand', 'classification',
        'circular_number', 'circular_date', 'generic_code', 'status',
    ];

    protected function casts(): array
    {
        return [
            'circular_date' => 'date',
            'status' => Status::class,
        ];
    }

    protected static function newFactory(): StockOutFactory
    {
        return StockOutFactory::new();
    }

    /**
     * Agotados vigentes: los únicos que bloquean líneas de solicitud.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', Status::Active);
    }

    /**
     * Ya hay otro agotado activo (no eliminado) con el mismo código genérico. Un genérico tiene como máximo un
     * agotado activo (decisión del 2026-12-09): lo validan SaveStockOut al guardar y StockOutPolicy al activar o
     * restaurar. Los inactivos sí se pueden repetir (ej. la copia de Duplicar o circulares anteriores).
     */
    public static function activeExistsFor(string $genericCode, ?int $ignoreId = null): bool
    {
        return self::query()->active()->where('generic_code', $genericCode)
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }

    /** Este agotado está (o quedaría) activo mientras otro activo ocupa su código genérico. */
    public function conflictsWithActive(): bool
    {
        return self::activeExistsFor($this->generic_code, $this->id);
    }

    /**
     * La copia nace inactiva para no marcar ítems como agotados antes de revisarla.
     * El resto de campos se copian tal cual; $actor no se usa (lo exige el contrato Duplicable).
     */
    public function prepareDuplicate(User $actor): void
    {
        $this->status = Status::Inactive;
    }

    /**
     * Alterna entre activo e inactivo y guarda (usado por las acciones masivas).
     * Solo afecta los ítems que se guarden después; los ya marcados como Agotado siguen así.
     */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }
}

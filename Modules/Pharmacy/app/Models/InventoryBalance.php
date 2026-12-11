<?php

declare(strict_types=1);

namespace Modules\Pharmacy\App\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Pharmacy\Database\Factories\InventoryBalanceFactory;
use Modules\Shopping\App\Models\Product;

/**
 * Saldo disponible de un ítem en Oficina Principal según la última carga del ERP.
 *
 * Tabla: pharmacy_inventory_balances. La llena ImportInventoryBalances (archivo "ispl" del
 * ERP: una fila por ítem con ProductId + Disponible sumados) y la consumen AssignSentQuantity
 * (descuenta lo asignado), la pantalla de asignación y el consolidado de pendientes.
 *
 * Cada carga reemplaza por completo la anterior. Los ítems de pendientes se cruzan
 * por código genérico: el saldo de un genérico es la suma de (disponible − asignado)
 * de todos los ítems del ERP homologados con ese código.
 * Ejemplo: genérico "A123" con dos ítems del ERP (disponible 100, asignado 30) y
 * (disponible 20, asignado 0) → saldo = (100 − 30) + (20 − 0) = 90.
 *
 * Campos clave:
 * - item: código del ítem en el ERP; se homologa con shopping_products.item. Si no existe
 *   en el catálogo se guarda igual con product_id nulo (ver scopeUnmatched()).
 * - available_quantity: lo disponible según el ERP en la fecha de corte (no cambia tras la carga).
 * - assigned_quantity: lo que Oficina Principal ya asignó a ítems de pendientes desde esta
 *   carga (nace en 0 y lo aumenta AssignSentQuantity).
 * - cut_off_date: fecha de corte que digita el usuario al cargar (solo informativa).
 *
 * Excepción a la regla de modelos: no lleva SoftDeletes ni Userstamps porque la tabla
 * es una foto que se reemplaza completa; created_by registra quién cargó y created_at
 * marca el momento de la carga (las asignaciones posteriores a esa hora descuentan saldo).
 *
 * @property int $id
 * @property string $item
 * @property string|null $product_name
 * @property int|null $product_id
 * @property string|null $generic_code
 * @property int $available_quantity
 * @property int $assigned_quantity
 * @property CarbonImmutable $cut_off_date
 * @property CarbonImmutable $created_at
 * @property int|null $created_by
 * @property-read Product|null $product
 * @property-read User|null $creator
 */
final class InventoryBalance extends Model
{
    /** @use HasFactory<InventoryBalanceFactory> */
    use HasFactory;

    protected $table = 'pharmacy_inventory_balances';

    protected $fillable = [
        'item', 'product_name', 'product_id', 'generic_code',
        'available_quantity', 'assigned_quantity', 'cut_off_date', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'available_quantity' => 'integer',
            'assigned_quantity' => 'integer',
            'cut_off_date' => 'date',
        ];
    }

    protected static function newFactory(): InventoryBalanceFactory
    {
        return InventoryBalanceFactory::new();
    }

    /**
     * Producto homologado del catálogo; incluye eliminados para no perder la homologación.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * Usuario que realizó la carga del archivo del ERP.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Ítems homologados con el catálogo (los únicos que se cruzan con los pendientes).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeMatched(Builder $query): Builder
    {
        return $query->whereNotNull('product_id');
    }

    /**
     * Ítems del ERP que no existen en el catálogo.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnmatched(Builder $query): Builder
    {
        return $query->whereNull('product_id');
    }

    /**
     * Saldo del ítem del ERP: disponible menos lo ya asignado desde la carga.
     * Ejemplo: disponible 100, asignado 30 → saldo 70.
     */
    public function balance(): int
    {
        return $this->available_quantity - $this->assigned_quantity;
    }

    /**
     * Saldo por código genérico para los códigos indicados.
     *
     * Fórmula por genérico: Σ(available_quantity − assigned_quantity) de los ítems homologados.
     * Ejemplo: ['A123', 'B456'] → ['A123' => 90, 'B456' => 0].
     * Solo devuelve los códigos que existen en la carga: un genérico sin ítems en el ERP no
     * aparece en el arreglo (quien consulta debe tratarlo como saldo 0). Los códigos repetidos
     * se depuran antes de consultar. Lista vacía → arreglo vacío sin ir a la base de datos.
     *
     * @param  array<int, string>  $genericCodes
     * @return array<string, int>
     */
    public static function balancesByGeneric(array $genericCodes): array
    {
        if ($genericCodes === []) {
            return [];
        }

        return self::query()->matched()
            ->whereIn('generic_code', array_values(array_unique($genericCodes)))
            ->groupBy('generic_code')
            ->selectRaw('generic_code, SUM(available_quantity - assigned_quantity) as balance')
            ->pluck('balance', 'generic_code')
            ->map(fn (mixed $balance): int => (int) $balance)
            ->all();
    }

    /**
     * Subconsulta de los códigos genéricos con saldo mayor que cero (filtro "solo con stock").
     *
     * Se usa dentro de un whereIn('generic_code', ...): un genérico entra si
     * Σ(disponible − asignado) > 0. Ejemplo: saldo 90 entra; saldo 0 o negativo no.
     *
     * @return Builder<self>
     */
    public static function genericCodesWithStock(): Builder
    {
        return self::query()->matched()
            ->select('generic_code')
            ->groupBy('generic_code')
            ->havingRaw('SUM(available_quantity - assigned_quantity) > 0');
    }

    /**
     * Primer registro de la carga vigente (fecha de corte, fecha y usuario de la carga), si existe.
     * Como cada carga reemplaza la tabla completa, cualquier fila sirve para leer esos datos;
     * se toma la de menor id. Devuelve null si nunca se ha cargado el archivo del ERP.
     */
    public static function currentLoad(): ?self
    {
        return self::query()->with('creator:id,name,lastname')->orderBy('id')->first();
    }

    /**
     * Momento de importación de la carga vigente (created_at compartido por sus filas); identifica la carga a la
     * que pertenecen las unidades descontadas de un ítem (PendingItem::load_assigned_at). Null sin carga.
     */
    public static function currentLoadAt(): ?CarbonImmutable
    {
        $loadedAt = self::query()->min('created_at');

        return $loadedAt === null ? null : CarbonImmutable::parse((string) $loadedAt);
    }
}

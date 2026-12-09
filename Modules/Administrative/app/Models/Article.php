<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Models;

use App\Contracts\Duplicable;
use App\Contracts\HasToggleableStatus;
use App\Enums\ProviderScope;
use App\Enums\Status;
use App\Models\CharacteristicOption;
use App\Models\Concerns\GeneratesCopyValues;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mattiverse\Userstamps\Traits\Userstamps;
use Modules\Administrative\Database\Factories\ArticleFactory;

/**
 * Artículo de consumo interno (Administrativo → Artículos). La categoría (Papelería, Aseo, Cafetería…) es una
 * opción de la característica supply_article_category.
 *
 * El nombre se guarda en mayúscula y es único. Los artículos de inventario propio (is_stocked) se
 * entregan desde el kardex; los demás se compran al proveedor del artículo.
 *
 * Tabla administrative_articles. Escritura con SaveArticle (asigna el código y valida el nombre único).
 *
 * @property int $id
 * @property string $code Consecutivo ART-0001 asignado al crear; nunca cambia.
 * @property string $name Nombre en MAYÚSCULA, único incluidos los eliminados (normalizeName()).
 * @property string|null $brand
 * @property string|null $description
 * @property string $category Texto de la opción de supply_article_category (no es llave foránea).
 * @property string $unit Texto de la opción de supply_article_unit, ej. "CAJA X 20".
 * @property int $preferred_provider_id Proveedor al que se compra (vinculación administrativa activa).
 * @property bool $is_stocked true = inventario propio: se entrega desde el kardex y lleva saldo.
 * @property int|null $max_request_quantity Tope POR MES por requisición; en la requisición se multiplica por los meses del período. null = sin tope.
 * @property int $stock_quantity Saldo actual del kardex (lo mantiene RegisterKardexMovement; no está en $fillable).
 * @property int|null $min_stock Saldo mínimo para la alerta de reposición; null = sin alerta.
 * @property string|null $image_path Ruta de la foto en el disco public (IMAGE_DIRECTORY).
 * @property list<int>|null $legacy_ids Ids del sistema anterior (solo para cargar el historial de requisiciones).
 * @property Status $status Activo = se ofrece en las requisiciones.
 * @property-read Provider|null $preferredProvider
 */
final class Article extends Model implements Duplicable, HasToggleableStatus
{
    use GeneratesCopyValues;

    /** @use HasFactory<ArticleFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    /** Característica con las categorías (Papelería, Aseo, Cafetería…): una requisición por categoría. */
    public const CATEGORY_CHARACTERISTIC_CODE = 'supply_article_category';

    /** Característica con las unidades de entrega (texto completo, ej. CAJA X 20). */
    public const UNIT_CHARACTERISTIC_CODE = 'supply_article_unit';

    /** Prefijo del consecutivo (ART-0001). */
    public const CODE_PREFIX = 'ART-';

    /** Carpeta de las fotos en el disco public. */
    public const IMAGE_DIRECTORY = 'administrative/articles';

    protected $table = 'administrative_articles';

    protected $fillable = [
        'name', 'brand', 'description', 'category', 'unit', 'preferred_provider_id',
        'is_stocked', 'min_stock', 'max_request_quantity', 'image_path', 'legacy_ids', 'status',
    ];

    protected function casts(): array
    {
        return [
            'is_stocked' => 'boolean',
            'max_request_quantity' => 'integer',
            'stock_quantity' => 'integer',
            'min_stock' => 'integer',
            'legacy_ids' => 'array',
            'status' => Status::class,
        ];
    }

    protected static function newFactory(): ArticleFactory
    {
        return ArticleFactory::new();
    }

    /**
     * Proveedor al que se compra el artículo (incluye eliminados para no perder el dato histórico).
     *
     * @return BelongsTo<Provider, $this>
     */
    public function preferredProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'preferred_provider_id')->withTrashed();
    }

    /**
     * Movimientos del kardex del artículo (solo tienen los de inventario propio).
     *
     * @return HasMany<KardexMovement, $this>
     */
    public function kardexMovements(): HasMany
    {
        return $this->hasMany(KardexMovement::class);
    }

    /**
     * En uso = tiene movimientos de kardex o aparece en una requisición o en una orden de compra. Un artículo en uso
     * no se elimina (ArticlePolicy::delete): solo se inactiva, para no dejar documentos con un artículo eliminado.
     * Las listas de precios no cuentan: el precio de un artículo eliminado simplemente deja de usarse.
     */
    public function isInUse(): bool
    {
        return $this->kardexMovements()->exists()
            || RequisitionItem::query()->where('article_id', $this->id)->exists()
            || PurchaseOrderItem::query()->where('article_id', $this->id)->exists();
    }

    /**
     * Saldo en el mínimo o por debajo: hay que reponer (solo si tiene mínimo).
     * Ej.: mínimo 10 → saldo 10 o menos = true; sin mínimo (null) siempre false.
     */
    public function needsRestock(): bool
    {
        return $this->min_stock !== null && $this->stock_quantity <= $this->min_stock;
    }

    /** Alterna Activo ↔ Inactivo y guarda (botón de estado del listado, HasToggleableStatus). */
    public function toggleStatus(): void
    {
        $this->status = $this->status === Status::Active ? Status::Inactive : Status::Active;
        $this->save();
    }

    /**
     * Solo activos (los que se ofrecen en las requisiciones).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', Status::Active);
    }

    /** URL pública de la foto, o null si no tiene. */
    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }

    /**
     * Proveedores elegibles: con vinculación administrativa activa, más el ya guardado ($keepId).
     *
     * @return array<int, string> id => "NOMBRE · NIT"
     */
    public static function providerOptions(?int $keepId = null): array
    {
        return Provider::query()
            ->where(fn (Builder $query) => $query->activeFor(ProviderScope::Administrative)
                ->when($keepId, fn (Builder $inner) => $inner->orWhere('id', $keepId)))
            ->orderBy('name')
            ->get(['id', 'name', 'identification'])
            ->mapWithKeys(fn (Provider $provider) => [$provider->id => "{$provider->name} · {$provider->identification}"])
            ->all();
    }

    /**
     * Categorías activas de la característica, más la ya guardada ($keep) aunque se haya inactivado, ordenadas
     * alfabéticamente. Llave y valor son el mismo texto (lo que se guarda en category).
     *
     * @return array<string, string>
     */
    public static function categoryOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::CATEGORY_CHARACTERISTIC_CODE)->all();

        if ($keep !== null && $keep !== '' && ! isset($options[$keep])) {
            $options[$keep] = $keep;
        }

        ksort($options);

        return $options;
    }

    /**
     * Ícono (Bootstrap Icons) de una categoría para las cajas de selección. Las categorías vienen de
     * Características y se pueden agregar sin tocar código: se reconocen por nombre (sin tildes ni mayúsculas)
     * y las demás usan un ícono genérico.
     */
    public static function categoryIcon(string $category): string
    {
        $name = Str::lower(Str::ascii($category));

        return match (true) {
            str_contains($name, 'papeler') => 'bi-pencil-square',
            str_contains($name, 'aseo') || str_contains($name, 'limpieza') => 'bi-droplet',
            str_contains($name, 'cafeter') => 'bi-cup-hot',
            default => 'bi-box-seam',
        };
    }

    /**
     * Unidades activas de la característica, más la ya guardada ($keep) aunque se haya inactivado, ordenadas
     * alfabéticamente. Llave y valor son el mismo texto (lo que se guarda en unit).
     *
     * @return array<string, string>
     */
    public static function unitOptions(?string $keep = null): array
    {
        $options = CharacteristicOption::forCharacteristicCode(self::UNIT_CHARACTERISTIC_CODE)->all();

        if ($keep !== null && $keep !== '' && ! isset($options[$keep])) {
            $options[$keep] = $keep;
        }

        ksort($options);

        return $options;
    }

    /**
     * Siguiente consecutivo ART-0001 (cuenta los eliminados). Dentro de una transacción bloquea las filas
     * para que dos creaciones simultáneas no repitan código; la llave única de code es la última defensa.
     *
     * Cálculo: toma la parte numérica de todos los códigos ART-…, su máximo (0 si no hay) y le suma 1, con
     * ceros a la izquierda hasta 4 dígitos. Ej.: último ART-0187 → ART-0188; pasado ART-9999 sigue ART-10000.
     */
    public static function nextCode(): string
    {
        $last = self::withTrashed()->where('code', 'like', self::CODE_PREFIX.'%')->lockForUpdate()->pluck('code')
            ->map(fn (string $code) => (int) substr($code, strlen(self::CODE_PREFIX)))
            ->max() ?? 0;

        return self::CODE_PREFIX.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Ajusta la copia del botón "Duplicar" (DuplicateRecord):
     * - código nuevo y nombre único con sufijo -COPIA (-COPIA-2…), recortado a 150 caracteres;
     * - nace Inactiva, para revisarla antes de ofrecerla en las requisiciones;
     * - no hereda el saldo del kardex ni los ids del sistema anterior (son del original);
     * - la foto se copia como archivo propio: si el original la cambia o la quita, la copia la conserva.
     */
    public function prepareDuplicate(User $actor): void
    {
        $this->code = self::nextCode();
        $this->name = $this->uniqueCopyValue('name', 150);
        $this->status = Status::Inactive;
        $this->stock_quantity = 0;
        $this->legacy_ids = null;

        if ($this->image_path !== null) {
            $disk = Storage::disk('public');
            $copy = self::IMAGE_DIRECTORY.'/'.Str::uuid().'.'.pathinfo($this->image_path, PATHINFO_EXTENSION);
            $this->image_path = $disk->exists($this->image_path) && $disk->copy($this->image_path, $copy) ? $copy : null;
        }
    }

    /** Nombre normalizado como se guarda: mayúscula y espacios simples. Ej.: "  resma   carta " → "RESMA CARTA". */
    public static function normalizeName(string $name): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}

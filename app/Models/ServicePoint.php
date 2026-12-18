<?php

namespace App\Models;

use App\Contracts\Duplicable;
use App\Enums\ServicePointStatus;
use App\Enums\ServicePointType;
use App\Models\Concerns\GeneratesCopyValues;
use Database\Factories\ServicePointFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Catálogo único de sedes/servicios de la organización (tabla `service_points`, permiso `service-points-*`).
 * En Administrativo cada sede es un C.U. de requisiciones y órdenes de compra; en
 * Farmacia es el destino de pendientes, ítems y productos nuevos (por `code`).
 *
 * Vive en App\Models (no dentro de un módulo de nwidart) a propósito:
 * Farmacia, Administrativo, Talento Humano y Contable lo van a referenciar
 * por igual, así que es dato compartido, no lógica específica de un proceso.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $abbreviation
 * @property ServicePointType $type
 * @property string|null $address
 * @property string|null $phone
 * @property int|null $minimum Umbral de inventario reservado para Farmacia (hoy sin uso, null).
 * @property int|null $maximum Umbral de inventario reservado para Farmacia (hoy sin uso, null).
 * @property ServicePointStatus $status
 */
class ServicePoint extends Model implements Duplicable
{
    use GeneratesCopyValues;

    /** @use HasFactory<ServicePointFactory> */
    use HasFactory;

    use SoftDeletes;
    use Userstamps;

    /**
     * Código de la Oficina Principal: sus usuarios gestionan pendientes de todas las sedes, eligen destinos
     * distintos a su sede e importan ítems de varios pendientes (User::worksAtHeadquarters()). Se decide por
     * código y no por ServicePointType::Headquarters.
     */
    public const HEADQUARTERS_CODE = '1';

    protected $fillable = [
        'code', 'name', 'abbreviation', 'type', 'address', 'phone', 'minimum', 'maximum', 'status',
    ];

    /**
     * La copia lleva código y abreviatura con sufijo COPIA y nace inactiva hasta corregirlos (ambos únicos,
     * máximo 20 caracteres). Ej.: código '12' → '12-COPIA'; abreviatura 'MONTERIA' → 'MONTERIA-COPIA'.
     */
    public function prepareDuplicate(User $actor): void
    {
        $this->code = $this->uniqueCopyValue('code', 20);
        $this->abbreviation = $this->uniqueCopyValue('abbreviation', 20);
        $this->status = ServicePointStatus::Inactive;
    }

    protected function casts(): array
    {
        return [
            'type' => ServicePointType::class,
            'status' => ServicePointStatus::class,
        ];
    }

    /**
     * Búsqueda del listado: contiene el término en código, nombre o abreviatura; sin término no filtra.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, fn (Builder $q) => $q->where(function (Builder $q) use ($term) {
            $q->where('code', 'like', "%{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('abbreviation', 'like', "%{$term}%");
        }));
    }

    /** Indica si es la Oficina Principal (código 1). */
    public function isHeadquarters(): bool
    {
        return $this->code === self::HEADQUARTERS_CODE;
    }

    /**
     * Dónde se usa la sede (columna que la referencia por id o por código). Cuentan también los registros
     * eliminados lógicamente. Las tablas de los módulos se revisan solo si existen (módulo instalado).
     */
    private const USAGES = [
        ['users', 'service_point_id', 'id', 'tiene usuarios asignados'],
        ['users', 'pending_service_point_id', 'id', 'es la sede preferida de pendientes de algún usuario'],
        ['hr_employees', 'service_point_id', 'id', 'tiene empleados asignados'],
        ['hr_contracts', 'service_point_id', 'id', 'tiene contratos de trabajo'],
        ['hr_contract_novelties', 'service_point_id', 'id', 'tiene novedades de contratos de trabajo'],
        ['pharmacy_pendings', 'destination_id', 'id', 'tiene pendientes de farmacia'],
        ['pharmacy_pending_items', 'destination_code', 'code', 'tiene ítems de pendientes de farmacia'],
        ['pharmacy_new_products', 'destination_code', 'code', 'tiene solicitudes de productos nuevos'],
        ['administrative_requisitions', 'service_point_id', 'id', 'tiene requisiciones'],
        ['administrative_purchase_order_items', 'service_point_id', 'id', 'tiene líneas de órdenes de compra'],
    ];

    /**
     * Motivo por el que la sede no se puede eliminar, o null si no está en uso (decisión del 2026-12-10).
     * La Oficina Principal (código 1) nunca se elimina: el sistema la reconoce por su código.
     * Ej.: sede con pendientes de farmacia → "La sede tiene pendientes de farmacia: inactívala en lugar de eliminarla."
     */
    public function usageReason(): ?string
    {
        if ($this->isHeadquarters()) {
            return 'La Oficina Principal no se elimina: el sistema la reconoce por su código.';
        }

        foreach (self::USAGES as [$table, $column, $key, $reason]) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $this->{$key})->exists()) {
                return "La sede {$reason}: inactívala en lugar de eliminarla.";
            }
        }

        return null;
    }

    /**
     * Filtra solo los puntos de un tipo dado (ej. solo farmacias).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfType(Builder $query, ServicePointType $type): Builder
    {
        return $query->where('type', $type);
    }
}

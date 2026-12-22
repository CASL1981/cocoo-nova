<?php

declare(strict_types=1);

namespace Modules\Sales\App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Actualización del formato del cliente registrada en el sistema anterior: solo el año y la fecha, sin el
 * formato digital. Se muestra como historial junto a las versiones del cliente.
 *
 * Tabla: sales_customer_legacy_updates (un registro por cliente y año). La llena CustomerSeeder con las
 * fechas 2021-2025 de la hoja sales_customers de DB.xlsx. Sin factory: solo la escribe la carga inicial.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $year Año calendario de la actualización.
 * @property CarbonImmutable|null $updated_on Fecha exacta, si se conoce.
 */
final class CustomerLegacyUpdate extends Model
{
    use SoftDeletes, Userstamps;

    protected $table = 'sales_customer_legacy_updates';

    protected $fillable = ['customer_id', 'year', 'updated_on'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'updated_on' => 'date'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

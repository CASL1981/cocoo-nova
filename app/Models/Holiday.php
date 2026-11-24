<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mattiverse\Userstamps\Traits\Userstamps;

/**
 * Día festivo (Configuración → Festivos). No tiene estado: si sobra se elimina y si falta se agrega.
 * Un festivo eliminado no cuenta como festivo y tampoco se vuelve a generar automáticamente.
 *
 * @property int $id
 * @property CarbonImmutable $date
 * @property string $name
 */
final class Holiday extends Model
{
    /** @use HasFactory<HolidayFactory> */
    use HasFactory, SoftDeletes, Userstamps;

    protected $fillable = ['date', 'name'];

    /**
     * La fecha se guarda siempre como Y-m-d (sin hora): así la clave única, la importación por fecha
     * y el filtro por año comparan igual en MySQL y en SQLite (pruebas).
     *
     * @return Attribute<CarbonImmutable, CarbonInterface|string>
     */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => CarbonImmutable::parse($value)->startOfDay(),
            set: fn (CarbonInterface|string $value) => CarbonImmutable::parse($value)->toDateString(),
        );
    }

    /**
     * Festivos de un año.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfYear(Builder $query, int $year): Builder
    {
        return $query->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"]);
    }

    private const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    /** Nombre del día de la semana en español (ej. lunes), sin depender del idioma de la aplicación. */
    public function weekdayName(): string
    {
        return self::WEEKDAYS[$this->date->dayOfWeek];
    }
}

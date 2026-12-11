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
 * Día festivo (tabla `holidays`, Configuración → Festivos, permiso `holidays-*`). No tiene estado: si sobra
 * se elimina y si falta se agrega. Un festivo eliminado no cuenta como festivo y tampoco se vuelve a generar
 * automáticamente (GenerateColombianHolidays revisa las fechas incluidas las eliminadas).
 * Lo consulta BusinessDays para todo cálculo en días hábiles; los 18 festivos de ley los calcula
 * ColombianHolidays::for($year).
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
     * Lectura: CarbonImmutable al inicio del día (00:00, zona America/Bogota). Escritura: acepta fecha o texto
     * que Carbon entienda; ej. '2026-12-25 15:30' o una fecha con hora → se guarda '2026-12-25'.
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
     * Festivos de un año: fechas entre el 1 de enero y el 31 de diciembre de $year, ambos incluidos
     * (comparación de texto Y-m-d, posible porque el accessor guarda la fecha sin hora).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfYear(Builder $query, int $year): Builder
    {
        return $query->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"]);
    }

    /** Índice = dayOfWeek de Carbon (0 = domingo ... 6 = sábado). */
    private const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    /** Nombre del día de la semana en español (ej. 2026-12-25 → viernes), sin depender del idioma de la aplicación. */
    public function weekdayName(): string
    {
        return self::WEEKDAYS[$this->date->dayOfWeek];
    }
}

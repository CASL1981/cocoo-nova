<?php

declare(strict_types=1);

namespace App\Actions\Holidays;

use App\Models\Holiday;
use App\Support\ColombianHolidays;
use Illuminate\Support\Facades\DB;

/**
 * Genera los festivos de Colombia de un año (Ley 51 de 1983) sin pisar lo registrado:
 * solo agrega las fechas que no existen. Una fecha eliminada a propósito no se vuelve a crear
 * y un nombre editado se conserva.
 */
final class GenerateColombianHolidays
{
    public function __construct(private readonly SaveHoliday $saveHoliday = new SaveHoliday) {}

    /**
     * Agrega los festivos de ley del año que aún no están registrados.
     *
     * Cálculo: ColombianHolidays::for($year) entrega ['Y-m-d' => nombre] (fijos, trasladables
     * al lunes y los que dependen de Pascua). Se restan las fechas ya registradas, INCLUIDAS
     * las eliminadas (withTrashed): así una fecha que alguien borró a propósito no reaparece.
     * Ej.: 2027 trae 18 festivos; si ya hay 17 (uno eliminado cuenta) → crea 1 y devuelve 1.
     * Todo en una transacción: o se crean todos los faltantes o ninguno.
     * ColombianHolidays rechaza años fuera de 1984–2200.
     *
     * @return int festivos creados
     */
    public function execute(int $year): int
    {
        $existing = Holiday::withTrashed()->ofYear($year)->pluck('date')
            ->map(fn ($date) => $date->toDateString())->all();

        $missing = array_diff_key(ColombianHolidays::for($year), array_flip($existing));

        DB::transaction(function () use ($missing): void {
            foreach ($missing as $date => $name) {
                $this->saveHoliday->execute(['date' => $date, 'name' => $name]);
            }
        });

        return count($missing);
    }
}

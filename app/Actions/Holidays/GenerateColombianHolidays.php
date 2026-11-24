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

    /** @return int festivos creados */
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

<?php

declare(strict_types=1);

namespace App\Actions\Holidays;

use App\Models\Holiday;

/**
 * Punto único de escritura de festivos (pantalla, importación y generación por ley).
 */
final class SaveHoliday
{
    /**
     * Crea (sin $holiday) o actualiza un festivo.
     *
     * La fecha se normaliza a Y-m-d en el accessor/mutator del modelo; la unicidad de la
     * fecha la valida el formulario o el importador antes de llegar aquí.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?Holiday $holiday = null): Holiday
    {
        $holiday ??= new Holiday;
        $holiday->fill($data)->save();

        return $holiday;
    }
}

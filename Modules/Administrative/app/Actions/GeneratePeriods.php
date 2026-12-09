<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Administrative\App\Models\Period;
use Modules\Administrative\App\Settings\AdministrativeSettings;

/**
 * Genera los períodos de un año con la frecuencia vigente (AdministrativeSettings::period_months).
 *
 * Empieza después del último período existente (o el 1 de enero del año) y crea períodos completos mientras
 * empiecen dentro del año. Así, si la frecuencia cambia a mitad de año, los nuevos siguen sin cruzarse con
 * los ya creados, que conservan sus fechas.
 */
final class GeneratePeriods
{
    public function __construct(
        private readonly SavePeriod $savePeriod,
        private readonly AdministrativeSettings $settings,
    ) {}

    /**
     * Crea, uno tras otro, los períodos del año que faltan (cada uno con SavePeriod, que calcula apertura, corte y
     * plazo de revisión).
     *
     * Ejemplo con frecuencia 2 meses y sin períodos en el año: ENE–FEB, MAR–ABR, …, NOV–DIC (6 períodos).
     * Si el último existente termina el 30/04, se generan desde MAY–JUN.
     *
     * @param  int  $year  año calendario a completar
     * @return int períodos creados
     */
    public function execute(int $year): int
    {
        // Meses que dura cada período (1, 2 o 3), según Parámetros del proceso.
        $months = $this->settings->period_months;
        $firstDay = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $lastEnd = Period::query()->max('ends_on');

        // Inicio del primer período nuevo: el día 1 del mes siguiente al fin del último período, si ese fin cae en el
        // año pedido o después; si no hay períodos o el último es de un año anterior, el 1 de enero del año.
        $start = $lastEnd !== null && CarbonImmutable::parse($lastEnd)->greaterThanOrEqualTo($firstDay)
            ? CarbonImmutable::parse($lastEnd)->addDay()->startOfMonth()
            : $firstDay;

        $created = 0;

        // Todo o nada: si un período falla la validación de SavePeriod no queda el año a medias.
        DB::transaction(function () use (&$start, &$created, $months, $year): void {
            // Se crean períodos mientras empiecen dentro del año; el último puede terminar en el año siguiente
            // (ej. frecuencia 3 desde NOV: NOV–ENE). addMonthsNoOverflow evita saltar de mes en fechas como el 31.
            while ($start->year === $year) {
                $this->savePeriod->execute(['starts_on' => $start->toDateString(), 'months' => $months]);
                $start = $start->addMonthsNoOverflow($months);
                $created++;
            }
        });

        return $created;
    }
}

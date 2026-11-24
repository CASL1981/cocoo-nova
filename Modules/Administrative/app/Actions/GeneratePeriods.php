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

    /** @return int períodos creados */
    public function execute(int $year): int
    {
        $months = $this->settings->period_months;
        $firstDay = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $lastEnd = Period::query()->max('ends_on');

        $start = $lastEnd !== null && CarbonImmutable::parse($lastEnd)->greaterThanOrEqualTo($firstDay)
            ? CarbonImmutable::parse($lastEnd)->addDay()->startOfMonth()
            : $firstDay;

        $created = 0;

        DB::transaction(function () use (&$start, &$created, $months, $year): void {
            while ($start->year === $year) {
                $this->savePeriod->execute(['starts_on' => $start->toDateString(), 'months' => $months]);
                $start = $start->addMonthsNoOverflow($months);
                $created++;
            }
        });

        return $created;
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Holiday;
use App\Settings\CompanySettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Punto único para contar días hábiles: corte de requisiciones, plazo de revisión del director,
 * recibido automático y tiempo de entrega.
 *
 * No son hábiles los domingos, los festivos registrados (Configuración → Festivos, sin los eliminados)
 * ni los sábados, salvo que Datos de la empresa marque el sábado como hábil.
 * Los festivos se consultan una vez por año y se guardan en la instancia: resolverla con
 * app(BusinessDays::class) en cada operación para no arrastrar datos de otra petición.
 */
final class BusinessDays
{
    /** @var array<int, array<string, true>> año => fechas Y-m-d festivas */
    private array $holidaysByYear = [];

    public function __construct(private readonly CompanySettings $settings) {}

    public function isBusinessDay(CarbonInterface|string $date): bool
    {
        $date = $this->normalize($date);

        if ($date->isSunday() || ($date->isSaturday() && ! $this->settings->saturday_is_business_day)) {
            return false;
        }

        return ! isset($this->holidays($date->year)[$date->toDateString()]);
    }

    /** La misma fecha si es hábil; si no, el siguiente día hábil (ej. corte del día 20 en domingo). */
    public function nextBusinessDay(CarbonInterface|string $date): CarbonImmutable
    {
        $date = $this->normalize($date);

        while (! $this->isBusinessDay($date)) {
            $date = $date->addDay();
        }

        return $date;
    }

    /** Fecha que resulta de sumar $days días hábiles después de $date (ej. 2 días tras el corte). */
    public function addBusinessDays(CarbonInterface|string $date, int $days): CarbonImmutable
    {
        if ($days < 0) {
            throw new InvalidArgumentException('Los días hábiles a sumar no pueden ser negativos.');
        }

        $date = $this->normalize($date);

        while ($days > 0) {
            $date = $date->addDay();
            if ($this->isBusinessDay($date)) {
                $days--;
            }
        }

        return $date;
    }

    /**
     * Días hábiles transcurridos entre dos fechas: cuenta los posteriores a $from hasta $to inclusive
     * (mismo día = 0). Si $to es anterior a $from, devuelve 0.
     */
    public function between(CarbonInterface|string $from, CarbonInterface|string $to): int
    {
        $date = $this->normalize($from);
        $to = $this->normalize($to);

        $count = 0;
        while ($date->lessThan($to)) {
            $date = $date->addDay();
            if ($this->isBusinessDay($date)) {
                $count++;
            }
        }

        return $count;
    }

    /** @return array<string, true> */
    private function holidays(int $year): array
    {
        return $this->holidaysByYear[$year] ??= array_fill_keys(
            Holiday::query()->ofYear($year)->pluck('date')
                ->map(fn (CarbonInterface $date) => $date->toDateString())->all(),
            true,
        );
    }

    private function normalize(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}

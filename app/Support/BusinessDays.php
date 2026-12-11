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
 * días sin confirmar el recibido (alerta del reporte de entregas) y tiempo de entrega.
 *
 * No son hábiles los domingos, los festivos registrados (Configuración → Festivos, sin los eliminados)
 * ni los sábados, salvo que CompanySettings::saturday_is_business_day esté encendido (interruptor en la
 * misma pantalla de Festivos).
 * Los festivos se consultan una vez por año y se guardan en la instancia: resolverla con
 * app(BusinessDays::class) en cada operación para no arrastrar datos de otra petición.
 *
 * Todas las fechas se normalizan al inicio del día (la hora se ignora). Ejemplos con sábado no hábil
 * (valor actual de CompanySettings::saturday_is_business_day = false) y el festivo martes 08/12/2026:
 * - isBusinessDay('2026-12-08') = false (festivo); isBusinessDay('2026-12-05') = false (sábado).
 * - nextBusinessDay('2026-12-05') = lunes 07/12/2026.
 * - addBusinessDays('2026-12-04', 2) = miércoles 09/12/2026 (salta sábado, domingo y el festivo del 8).
 * - between('2026-12-04', '2026-12-09') = 2 (lunes 7 y miércoles 9).
 */
final class BusinessDays
{
    /**
     * Caché por instancia de los festivos ya consultados, para no repetir la consulta en cada día del ciclo.
     *
     * @var array<int, array<string, true>> año => fechas Y-m-d festivas
     */
    private array $holidaysByYear = [];

    public function __construct(private readonly CompanySettings $settings) {}

    /**
     * Indica si la fecha es hábil: no es domingo, no es sábado (salvo que el sábado esté marcado como
     * hábil en Configuración → Festivos) y no está en la tabla de festivos (los eliminados no cuentan).
     */
    public function isBusinessDay(CarbonInterface|string $date): bool
    {
        $date = $this->normalize($date);

        if ($date->isSunday() || ($date->isSaturday() && ! $this->settings->saturday_is_business_day)) {
            return false;
        }

        return ! isset($this->holidays($date->year)[$date->toDateString()]);
    }

    /**
     * La misma fecha si es hábil; si no, el siguiente día hábil (ej. corte del día 20 en domingo → lunes 21).
     * Ejemplo: sábado 05/12/2026 → lunes 07/12/2026.
     */
    public function nextBusinessDay(CarbonInterface|string $date): CarbonImmutable
    {
        $date = $this->normalize($date);

        while (! $this->isBusinessDay($date)) {
            $date = $date->addDay();
        }

        return $date;
    }

    /**
     * Fecha que resulta de sumar $days días hábiles después de $date (ej. 2 días tras el corte).
     * El día de partida no cuenta aunque sea hábil: se avanza de a un día y solo se descuentan los hábiles.
     * Con $days = 0 devuelve la misma fecha, sea o no hábil. Días negativos lanzan InvalidArgumentException.
     * Ejemplo: viernes 04/12/2026 + 2 → sáb. y dom. no cuentan, lun. 07 = 1, mar. 08 festivo, mié. 09 = 2.
     */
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
     * Ejemplo: del viernes 04/12/2026 al miércoles 09/12/2026 = 2 (lunes 7 y miércoles 9; el 8 es festivo).
     * Es el inverso de addBusinessDays: between($d, addBusinessDays($d, n)) = n.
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

    /**
     * Festivos del año como conjunto (fecha Y-m-d => true) para buscarlos con isset; se consulta una sola
     * vez por año y por instancia.
     *
     * @return array<string, true>
     */
    private function holidays(int $year): array
    {
        return $this->holidaysByYear[$year] ??= array_fill_keys(
            Holiday::query()->ofYear($year)->pluck('date')
                ->map(fn (CarbonInterface $date) => $date->toDateString())->all(),
            true,
        );
    }

    /** Convierte la fecha (objeto o texto) a inmutable al inicio del día, para comparar solo fechas. */
    private function normalize(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date)->startOfDay();
    }
}

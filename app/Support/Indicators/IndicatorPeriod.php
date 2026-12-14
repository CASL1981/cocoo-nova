<?php

declare(strict_types=1);

namespace App\Support\Indicators;

use Carbon\CarbonImmutable;

/**
 * Período de las pantallas de indicadores (2026-12-14): un mes o un año completo (mes 0). previous() da el período
 * con el que se compara: el mes anterior o el año anterior.
 */
final readonly class IndicatorPeriod
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(public int $year, public int $month)
    {
        $this->from = $month === 0 ? CarbonImmutable::create($year)->startOfYear() : CarbonImmutable::create($year, $month)->startOfMonth();
        $this->to = $month === 0 ? $this->from->endOfYear() : $this->from->endOfMonth();
    }

    /** Mes anterior (enero → diciembre del año anterior) o año anterior. */
    public function previous(): self
    {
        if ($this->month === 0) {
            return new self($this->year - 1, 0);
        }

        $previous = $this->from->subMonth();

        return new self($previous->year, $previous->month);
    }

    /** "diciembre 2026" o "año 2026". */
    public function label(): string
    {
        return $this->month === 0 ? "año {$this->year}" : $this->from->translatedFormat('F Y');
    }

    /**
     * Variación porcentual frente al período anterior; null sin base de comparación (anterior en cero).
     * Ej. 12 frente a 10 → 20; 8 frente a 10 → -20.
     */
    public static function change(int|float $current, int|float $previous): ?int
    {
        return $previous == 0 ? null : (int) round(($current - $previous) / $previous * 100);
    }
}

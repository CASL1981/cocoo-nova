<?php

declare(strict_types=1);

namespace Modules\HumanResources\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Clase de riesgo laboral para la afiliación a la ARL (Decreto 1772 de 1994, tarifas mínimas por clase). La fija la
 * ley, por eso es un enum y no una lista de Características. Ej.: Riesgo I = 0,522 % del salario.
 */
enum ArlRiskLevel: string
{
    use HasLabelOptions;

    case I = 'I';
    case II = 'II';
    case III = 'III';
    case IV = 'IV';
    case V = 'V';

    /** Tarifa de cotización en porcentaje (ej. 0.522). */
    public function rate(): float
    {
        return match ($this) {
            self::I => 0.522,
            self::II => 1.044,
            self::III => 2.436,
            self::IV => 4.350,
            self::V => 6.960,
        };
    }

    /** "Riesgo I - 0,522 %", como lo imprime la novedad de ingreso. */
    public function label(): string
    {
        return 'Riesgo '.$this->value.' - '.number_format($this->rate(), 3, ',', '.').' %';
    }
}

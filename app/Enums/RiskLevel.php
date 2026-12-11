<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Nivel de riesgo de un proveedor; lo calcula el sistema al guardar el FO-300-01 (ver PersonType::riskLevel(),
 * que depende del tipo de persona y de si es PEP) y se copia a providers.risk_level como resumen de la versión vigente.
 */
enum RiskLevel: string
{
    use HasLabelOptions;

    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => 'Alto',
            self::Medium => 'Medio',
            self::Low => 'Bajo',
        };
    }

    /** Clase Bootstrap del distintivo: rojo alto, amarillo medio, verde bajo. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::High => 'bg-danger',
            self::Medium => 'bg-warning text-dark',
            self::Low => 'bg-success',
        };
    }
}

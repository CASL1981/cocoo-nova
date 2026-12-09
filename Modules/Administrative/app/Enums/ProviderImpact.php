<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Impacto del proveedor en el FO-400-37 según el bien o servicio que ofrece. El formato lo convierte en
 * puntaje (Alto = 2, Medio = 1, Bajo = 0).
 */
enum ProviderImpact: string
{
    use HasLabelOptions;

    // Impacto alto: el proveedor administrativo activo con este impacto se reevalúa cada año (FO-400-38).
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    /** Texto en español: "Alto", "Medio" o "Bajo". */
    public function label(): string
    {
        return match ($this) {
            self::High => 'Alto',
            self::Medium => 'Medio',
            self::Low => 'Bajo',
        };
    }

    /** Puntaje del formato FO-400-37: Alto = 2, Medio = 1, Bajo = 0 (valores fijos del formato físico). */
    public function score(): int
    {
        return match ($this) {
            self::High => 2,
            self::Medium => 1,
            self::Low => 0,
        };
    }

    /** Clase Bootstrap de la etiqueta: rojo Alto, amarillo Medio, verde Bajo. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::High => 'bg-danger',
            self::Medium => 'bg-warning text-dark',
            self::Low => 'bg-success',
        };
    }
}

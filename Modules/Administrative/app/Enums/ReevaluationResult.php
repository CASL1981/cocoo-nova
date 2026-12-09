<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Resultado de la reevaluación FO-400-38: 71–100 Aprobado, 61–70 Condicional, 60 o menos Suspendido (el formato pone
 * el 60 en dos rangos; decisión: es Suspendido). Solo informa: no cambia la vinculación ni bloquea compras.
 */
enum ReevaluationResult: string
{
    use HasLabelOptions;

    // Calificación mayor a 70.
    case Approved = 'approved';
    // Calificación mayor a 60 y hasta 70.
    case Conditional = 'conditional';
    // Calificación de 60 o menos.
    case Suspended = 'suspended';

    /**
     * Resultado según la calificación (0 a 100, calculada por Reevaluation): > 70 Aprobado, > 60 Condicional, el resto
     * Suspendido. Ej.: 73 → Aprobado; 70 → Condicional; 60 → Suspendido. Los límites usan ">" estricto porque la
     * calificación puede tener decimales (70,5 ya es Aprobado).
     */
    public static function for(float $score): self
    {
        return match (true) {
            $score > 70 => self::Approved,
            $score > 60 => self::Conditional,
            default => self::Suspended,
        };
    }

    /** Texto en español del resultado. */
    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Aprobado',
            self::Conditional => 'Condicional',
            self::Suspended => 'Suspendido',
        };
    }

    /** Rango del formato, para la tabla de resultados (texto informativo; la regla real está en for()). */
    public function range(): string
    {
        return match ($this) {
            self::Approved => '71 - 100',
            self::Conditional => '61 - 70',
            self::Suspended => '≤ 60',
        };
    }

    /** Clase Bootstrap de la etiqueta: verde Aprobado, amarillo Condicional, rojo Suspendido. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Approved => 'bg-success',
            self::Conditional => 'bg-warning text-dark',
            self::Suspended => 'bg-danger',
        };
    }
}

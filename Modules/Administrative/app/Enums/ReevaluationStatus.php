<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de una reevaluación: en Borrador se califica y se cargan soportes; Finalizada no se modifica (se reabre con
 * el permiso de reversar).
 */
enum ReevaluationStatus: string
{
    use HasLabelOptions;

    // Estado al crearla (ReevaluationWorkflow::create) y al reabrirla: calificación y resultado vacíos hasta finalizar.
    case Draft = 'draft';
    // Cerrada con su calificación y resultado guardados (ReevaluationWorkflow::finalize).
    case Finalized = 'finalized';

    /** Texto en español del estado. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Finalized => 'Finalizada',
        };
    }

    /** Clase Bootstrap de la etiqueta del estado. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary',
            self::Finalized => 'bg-primary',
        };
    }
}

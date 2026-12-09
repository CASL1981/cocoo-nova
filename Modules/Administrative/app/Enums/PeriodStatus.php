<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado guardado de un período. Mientras está abierto, su etapa visible (Programado, Abierto, En
 * revisión, Revisión vencida) se deriva de las fechas: ver Period::phaseLabel().
 */
enum PeriodStatus: string
{
    use HasLabelOptions;

    // Estado inicial al generar o crear el período: recibe pedidos entre opens_on y el corte, y luego se revisa.
    case Open = 'open';
    // Administrativa inició la gestión (RequisitionManagement::start()): cantidades congeladas, entregas y compras.
    case Management = 'management';
    // Período terminado: solo consulta (Period::isClosed()). Hoy ninguna acción del módulo lo asigna.
    case Closed = 'closed';

    /** Texto en español del estado guardado (la etapa detallada la da Period::phaseLabel()). */
    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierto',
            self::Management => 'En gestión',
            self::Closed => 'Cerrado',
        };
    }
}

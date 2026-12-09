<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de requisición: la ordinaria la crea el empleado (una por período y categoría); la extraordinaria la
 * habilita Administrativa para un empleado puntual, con justificación.
 */
enum RequisitionType: string
{
    use HasLabelOptions;

    // Pedido normal del período: solo se crea y envía hasta el corte.
    case Ordinary = 'ordinary';
    // Pedido adicional habilitado después (o además) de la ordinaria; no depende del corte para editarse.
    // También se usa para el segundo pedido de una misma categoría en el historial del sistema anterior.
    case Extraordinary = 'extraordinary';

    /** Texto en español del tipo. */
    public function label(): string
    {
        return match ($this) {
            self::Ordinary => 'Ordinaria',
            self::Extraordinary => 'Extraordinaria',
        };
    }
}

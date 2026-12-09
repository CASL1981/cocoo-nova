<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de proveedor del FO-400-37 (Criterios de evaluación de proveedores): suministra un bien o presta un servicio.
 * Se elige al crear el criterio de evaluación (EvaluationCriterion::$supply_type) y aparece en su etiqueta.
 */
enum SupplyType: string
{
    use HasLabelOptions;

    // El proveedor suministra un bien (ej. papelería, insumos de aseo).
    case Good = 'good';
    // El proveedor presta un servicio (ej. fumigación, mantenimiento).
    case Service = 'service';

    /** Texto en español para pantallas, Excel y PDF: "Bien" o "Servicio". */
    public function label(): string
    {
        return match ($this) {
            self::Good => 'Bien',
            self::Service => 'Servicio',
        };
    }
}

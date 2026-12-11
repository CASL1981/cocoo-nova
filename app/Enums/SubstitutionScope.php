<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Alcance de un reemplazo de director (decisión del usuario del 2026-11-19).
 *
 * - All: el reemplazo tiene todas las facultades del proceso (vacaciones, licencias), también en proveedores.
 * - Requisitions: solo revisa requisiciones del proceso (ej. el director de Financiero revisa las del director
 *   de Gerencia como reemplazo permanente, sin poder aprobar como Gerencia en el FO-300-01).
 */
enum SubstitutionScope: string
{
    use HasLabelOptions;

    case All = 'all';
    case Requisitions = 'requisitions';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Todas las funciones',
            self::Requisitions => 'Solo requisiciones',
        };
    }

    /** Clase Bootstrap del distintivo en el listado de reemplazos. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::All => 'bg-primary',
            self::Requisitions => 'bg-info',
        };
    }

    /**
     * Alcances que cubren una función: las requisiciones las revisan ambos; lo demás solo "Todas las funciones".
     * Ej.: covering(true) = ['all', 'requisitions']; covering(false) = ['all'] (proveedores, órdenes de compra).
     * Lo usa ProcessSubstitution::covering() para filtrar los reemplazos vigentes con whereIn('scope', ...).
     *
     * @return list<string>
     */
    public static function covering(bool $forRequisitions): array
    {
        return $forRequisitions ? [self::All->value, self::Requisitions->value] : [self::All->value];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de movimiento del kardex.
 */
enum KardexMovementType: string
{
    use HasLabelOptions;

    case Opening = 'opening';
    case Entry = 'entry';
    case Exit = 'exit';
    case Adjustment = 'adjustment';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Opening => 'Saldo inicial',
            self::Entry => 'Entrada',
            self::Exit => 'Salida',
            self::Adjustment => 'Ajuste',
            self::Void => 'Anulación',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Opening => 'bg-secondary',
            self::Entry => 'bg-success',
            self::Exit => 'bg-primary',
            self::Adjustment => 'bg-warning text-dark',
            self::Void => 'bg-danger',
        };
    }

    /**
     * Tipos que se registran a mano desde el detalle del kardex.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Entry, self::Exit, self::Adjustment];
    }
}

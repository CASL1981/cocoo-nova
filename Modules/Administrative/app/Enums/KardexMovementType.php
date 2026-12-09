<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de movimiento del kardex (KardexMovement::$type). Todos se registran con RegisterKardexMovement; la
 * cantidad del movimiento lleva signo (positiva suma al saldo, negativa resta) y el tipo solo dice su origen.
 */
enum KardexMovementType: string
{
    use HasLabelOptions;

    // Saldo inicial del artículo: se registra una sola vez y solo si el artículo no tiene movimientos
    // (a mano o con la importación de saldos iniciales).
    case Opening = 'opening';
    // Entrada de mercancía: registro manual o recepción de una orden de compra / caja menor.
    case Entry = 'entry';
    // Salida a un empleado: manual o desde la entrega de una requisición; siempre exige quién recibe (received_by).
    case Exit = 'exit';
    // Ajuste de inventario (suma o resta) por conteo físico; exige observación.
    case Adjustment = 'adjustment';
    // Anulación: movimiento contrario a otro (voided_movement_id), fechado el día en que se anula.
    case Void = 'void';

    /** Texto en español del tipo para el detalle del kardex y la exportación. */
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

    /** Clase Bootstrap de la etiqueta de color: verde entrada, azul salida, amarillo ajuste, rojo anulación. */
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
     * Tipos que se registran a mano desde el detalle del kardex. El saldo inicial tiene su propio botón
     * e importación y la anulación se hace sobre un movimiento existente, por eso no están en la lista.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Entry, self::Exit, self::Adjustment];
    }
}

<?php

namespace App\Enums;

/**
 * Estado genérico Activo/Inactivo, reutilizable en cualquier catálogo
 * nuevo del proyecto que no necesite estados propios más específicos
 * (a diferencia de, por ejemplo, el ciclo de vida de Pending con PendingStatus).
 * Un registro inactivo no se ofrece en los selects pero se conserva en lo ya guardado;
 * en los listados su fila se pinta amarilla (HasBulkRowActions::rowStatusClass()).
 */
enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Inactive => 'Inactivo',
        };
    }

    /** Clase Bootstrap del distintivo: morado (primary) activo, rojo inactivo. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-primary',
            self::Inactive => 'bg-danger',
        };
    }

    /**
     * Opciones [valor => etiqueta] para selects y filtros: ['active' => 'Activo', 'inactive' => 'Inactivo'].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}

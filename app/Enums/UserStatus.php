<?php

namespace App\Enums;

/**
 * Estado de la cuenta de un usuario (users.status). Solo Active puede usar la aplicación: el middleware
 * ensure.active (EnsureUserIsActive) cierra la sesión de un usuario Pending o Inactive en su siguiente petición.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Pending = 'pending';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Pending => 'Pendiente',
            self::Inactive => 'Inactivo',
        };
    }

    // Colores de la pantalla: morado (primary), naranja (warning), rojo (danger)
    public function badgeClass(): string
    {
        return match ($this) {
            self::Active => 'bg-primary',
            self::Pending => 'bg-warning',
            self::Inactive => 'bg-danger',
        };
    }

    /**
     * Opciones [valor => etiqueta] para selects y filtros del listado de usuarios.
     *
     * @return string[]
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}

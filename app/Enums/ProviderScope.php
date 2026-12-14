<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Tipo de proveedor según el proceso que lo gestiona.
 *
 * Cada tipo tiene su propia línea de permisos y su pantalla en el módulo del proceso:
 * Administrativo (papelería, cafetería y otros) en Administrative y Comercial
 * (medicamentos y dispositivos médicos) en Shopping. Aprueba el director del proceso indicado.
 */
enum ProviderScope: string
{
    use HasLabelOptions;

    // Pantallas administrative-providers.* (Modules/Administrative); admite proveedores básicos.
    case Administrative = 'administrative';
    // Pantallas commercial-providers.* (Modules/Shopping); siempre con FO-300-01 y segmento comercial.
    case Commercial = 'commercial';

    /** Nombre del tipo de proveedor en pantallas y mensajes. */
    public function label(): string
    {
        return match ($this) {
            self::Administrative => 'Administrativo',
            self::Commercial => 'Comercial',
        };
    }

    /** Slug de permisos de PermissionCatalog; también es el prefijo de los nombres de sus rutas. */
    /** Adjetivo en plural y minúscula para los títulos: "Proveedores administrativos", "Proveedores comerciales". */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Administrative => 'administrativos',
            self::Commercial => 'comerciales',
        };
    }

    public function module(): string
    {
        return match ($this) {
            self::Administrative => 'administrative-providers',
            self::Commercial => 'commercial-providers',
        };
    }

    /**
     * Indica si todo proveedor del proceso debe diligenciar el FO-300-01 desde su registro.
     * Verdadero solo en Comercial; los administrativos pueden ser básicos y solo exigen el
     * formato cuando una orden o el acumulado mensual supera el tope (2 SMMLV).
     */
    public function requiresForm(): bool
    {
        return $this === self::Commercial;
    }

    /** Nombre del proceso (tabla processes) cuyo director aprueba la vinculación. */
    public function processName(): string
    {
        return match ($this) {
            self::Administrative => 'Administrativo',
            self::Commercial => 'Comercial',
        };
    }
}

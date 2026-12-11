<?php

namespace App\Enums;

/**
 * Clasifica un ServicePoint según su naturaleza dentro de la organización, sin acoplarse a nombres
 * o códigos específicos. Hoy lo usan las órdenes de compra (PurchaseOrderGroup::forServicePointType():
 * Headquarters → orden de Oficina Principal, cualquier otro tipo → orden de Farmacias) y el scope
 * ServicePoint::ofType(). Ojo: ser "Oficina Principal" para permisos de Farmacia se decide por el código
 * de la sede (ServicePoint::HEADQUARTERS_CODE), no por este tipo.
 */
enum ServicePointType: string
{
    case Headquarters = 'headquarters';
    case Pharmacy = 'pharmacy';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Headquarters => 'Oficina Principal',
            self::Pharmacy => 'Farmacia',
            self::Other => 'Otro',
        };
    }

    /**
     * Opciones [valor => etiqueta] para el select del formulario de sedes.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}

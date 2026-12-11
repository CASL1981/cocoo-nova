<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Resultado de evaluar una orden de compra frente a la situación del proveedor.
 *
 * Permitida: sin restricciones. FO-300-01 requerido: la orden o el acumulado mensual del proceso
 * supera el tope y el proveedor no tiene formato vigente; la orden se permite con alerta y el
 * proveedor queda marcado. Bloqueada: el formato está vencido o la vinculación no está activa.
 *
 * Lo calcula ProviderPurchaseRules::evaluate(). Tope = SMMLV del año × múltiplo
 * (CompanySettings::minimum_wages y provider_form_wage_multiplier, hoy 2). Ej. hipotético: con un
 * SMMLV de 1.500.000 el tope es 3.000.000; una orden de 3.200.000 (con IVA) a un proveedor sin
 * formato vigente queda "FO-300-01 requerido". No se guarda: se evalúa en cada orden.
 */
enum ProviderPurchaseStatus: string
{
    case Allowed = 'allowed';
    case FormRequired = 'form_required';
    case Blocked = 'blocked';

    /** Texto del resultado que se muestra en la alerta de la orden de compra. */
    public function label(): string
    {
        return match ($this) {
            self::Allowed => 'Permitida',
            self::FormRequired => 'Permitida: FO-300-01 requerido',
            self::Blocked => 'Bloqueada',
        };
    }

    /** La orden de compra puede registrarse o aprobarse. */
    public function allowsOrder(): bool
    {
        return $this !== self::Blocked;
    }
}

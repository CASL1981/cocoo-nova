<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Situación de un proveedor frente al formato FO-300-01 (se calcula, no se guarda).
 *
 * Sin FO-300-01: proveedor básico (compras menores a 2 SMMLV). En trámite: su primera versión
 * aún no se aprueba. Vigente: tiene versión aprobada dentro del año. Vencido: pasó la fecha de
 * la actualización anual; no puede recibir órdenes de compra hasta actualizarlo.
 *
 * Cálculo (Provider::formStatus()): sin versión vigente (current_version_id nulo) → En trámite
 * si hay una versión abierta, si no Sin FO-300-01; con versión vigente → Vencido cuando
 * next_update_on ≤ hoy, si no Vigente. Ej.: aprobada el 10/03/2026 → next_update_on 10/03/2027;
 * el 09/03/2027 es Vigente y desde el 10/03/2027 es Vencido.
 */
enum ProviderFormStatus: string
{
    use HasLabelOptions;

    case None = 'none';
    case InProgress = 'in_progress';
    case Current = 'current';
    case Expired = 'expired';

    /** Texto de la columna "FO-300-01" del listado y su filtro. */
    public function label(): string
    {
        return match ($this) {
            self::None => 'Sin FO-300-01',
            self::InProgress => 'En trámite',
            self::Current => 'Vigente',
            self::Expired => 'Vencido',
        };
    }

    /** Clases Bootstrap del badge: gris claro sin formato, azul en trámite, verde vigente, rojo vencido. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::None => 'bg-light text-dark border',
            self::InProgress => 'bg-info',
            self::Current => 'bg-success',
            self::Expired => 'bg-danger',
        };
    }
}

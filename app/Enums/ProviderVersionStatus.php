<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de una versión (vinculación o actualización) del formato FO-300-01.
 *
 * Borrador → En verificación → (Cumplimiento si es PEP) → En aprobación → Aprobada.
 * Cualquier revisión puede rechazarla, y "Devolver" la regresa a Borrador.
 * Una Rechazada no se reemplaza: "Corregir FO-300-01" la vuelve a Borrador con el mismo número.
 * Cada paso se firma electrónicamente (SignatureStep) y volver a Borrador anula esas firmas.
 */
enum ProviderVersionStatus: string
{
    use HasLabelOptions;

    // Se diligencia y edita; único estado editable.
    case Draft = 'draft';
    // Enviada: la revisa un verificador (permiso process + cargo autorizado).
    case Verification = 'verification';
    // Solo si es PEP: visto bueno del oficial de cumplimiento (o su suplente).
    case Compliance = 'compliance';
    // La aprueba el director del proceso de cada vinculación (o su reemplazo vigente).
    case Approval = 'approval';
    // Terminal: pasa a ser la versión vigente del proveedor.
    case Approved = 'approved';
    // Terminal salvo "Corregir FO-300-01"; se conserva el motivo.
    case Rejected = 'rejected';

    /** Texto del estado en la ficha, el historial por años y el PDF. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Verification => 'En verificación',
            self::Compliance => 'Cumplimiento',
            self::Approval => 'En aprobación',
            self::Approved => 'Aprobada',
            self::Rejected => 'Rechazada',
        };
    }

    /** Clases Bootstrap del badge según el estado. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary',
            self::Verification => 'bg-info',
            self::Compliance => 'bg-warning text-dark',
            self::Approval => 'bg-primary',
            self::Approved => 'bg-success',
            self::Rejected => 'bg-danger',
        };
    }

    /** La versión sigue en trámite; solo puede haber una abierta por proveedor. */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Approved, self::Rejected], true);
    }

    /** Estados de revisión, en los que se puede rechazar o devolver a Borrador. */
    public function isUnderReview(): bool
    {
        return in_array($this, [self::Verification, self::Compliance, self::Approval], true);
    }

    /**
     * Estados abiertos, para consultas (whereIn). Debe coincidir con isOpen(): todos menos
     * Aprobada y Rechazada.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Draft, self::Verification, self::Compliance, self::Approval];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Sales\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de una versión (vinculación o actualización) del formato de clientes FO-300-14 / FO-300-36.
 *
 * Borrador → En verificación → (Cumplimiento si es PEP o asociado) → En aprobación → Aprobada; cualquier
 * revisión puede rechazarla y "Devolver" la regresa a Borrador (CustomerWorkflow). Solo el Borrador se edita.
 */
enum CustomerVersionStatus: string
{
    use HasLabelOptions;

    case Draft = 'draft';
    case Verification = 'verification';
    case Compliance = 'compliance';
    case Approval = 'approval';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** Texto del estado en el detalle y el PDF. */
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

    /** Etapas de revisión: en ellas se rechaza o se devuelve a Borrador. */
    public function isUnderReview(): bool
    {
        return in_array($this, [self::Verification, self::Compliance, self::Approval], true);
    }

    /**
     * Estados en trámite (solo puede haber una versión abierta por cliente).
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Draft, self::Verification, self::Compliance, self::Approval];
    }
}

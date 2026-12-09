<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Estado de la requisición.
 *
 * - Antes de la revisión: Borrador, Enviada, No enviada.
 * - Revisión del director (paso 8): Aprobada, Aprobada con ajustes (Adjusted: cambió alguna cantidad) o
 *   Rechazada (definitivo).
 * - Gestión y entrega (paso 9): En gestión (cantidades congeladas al iniciar la gestión del período y la
 *   categoría), Entregada parcial (hay entregas y aún falta algo), Entregada (nada pendiente; falta confirmar
 *   el recibido), Recibida o Recibida con novedad.
 * - Cerrada (2026-11-24): requisición inicial cargada del sistema anterior (historial de consumo para las alertas).
 *   Solo consulta: no se revisa, no entra a la gestión ni se entrega.
 */
enum RequisitionStatus: string
{
    use HasLabelOptions;

    // El empleado la está diligenciando; solo él la edita.
    case Draft = 'draft';
    // Enviada a revisión del director.
    case Submitted = 'submitted';
    // Pasó el corte en Borrador sin enviarse (RequisitionWorkflow::markUnsubmitted).
    case NotSubmitted = 'not_submitted';
    case Approved = 'approved';
    case Adjusted = 'adjusted';
    case Rejected = 'rejected';
    case InManagement = 'in_management';
    case PartiallyDelivered = 'partially_delivered';
    case Delivered = 'delivered';
    case Received = 'received';
    case ReceivedWithIssue = 'received_with_issue';
    case Closed = 'closed';

    /** Texto en español del estado. */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Submitted => 'Enviada',
            self::NotSubmitted => 'No enviada',
            self::Approved => 'Aprobada',
            self::Adjusted => 'Aprobada con ajustes',
            self::Rejected => 'Rechazada',
            self::InManagement => 'En gestión',
            self::PartiallyDelivered => 'Entregada parcial',
            self::Delivered => 'Entregada',
            self::Received => 'Recibida',
            self::ReceivedWithIssue => 'Recibida con novedad',
            self::Closed => 'Cerrada',
        };
    }

    /** Clase Bootstrap de la etiqueta de color del estado. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary',
            self::Submitted => 'bg-success',
            self::NotSubmitted => 'bg-warning text-dark',
            self::Approved => 'bg-primary',
            self::Adjusted => 'bg-info',
            self::Rejected => 'bg-danger',
            self::InManagement => 'bg-dark',
            self::PartiallyDelivered => 'bg-warning text-dark',
            self::Delivered => 'bg-info text-dark',
            self::Received => 'bg-success',
            self::ReceivedWithIssue => 'bg-danger',
            self::Closed => 'bg-light text-dark border',
        };
    }

    /** Ya pasó por la revisión del director (incluye las etapas posteriores de gestión y entrega). */
    public function isReviewed(): bool
    {
        return $this === self::Rejected || $this->isApproved();
    }

    /** Aprobada (con o sin ajustes), incluidas las etapas de gestión y entrega. */
    public function isApproved(): bool
    {
        return in_array($this, [self::Approved, self::Adjusted], true) || $this->isManaged();
    }

    /** Ya inició su gestión: sus cantidades están congeladas y se entrega. */
    public function isManaged(): bool
    {
        return in_array($this, self::managed(), true);
    }

    /**
     * Estados que ve el director en su bandeja: todo lo enviado (pendiente o ya revisado), sin Borrador, No enviada
     * ni Cerrada.
     *
     * @return list<self>
     */
    public static function reviewQueue(): array
    {
        return [self::Submitted, self::Approved, self::Adjusted, self::Rejected, ...self::managed()];
    }

    /** @return list<self> Estados de la gestión y la entrega (paso 9). */
    public static function managed(): array
    {
        return [self::InManagement, self::PartiallyDelivered, self::Delivered, self::Received, self::ReceivedWithIssue];
    }

    /**
     * Estados cuyo aprobado cuenta como consumo para las alertas (paso 11): aprobadas, en gestión o entregadas y las
     * Cerradas del sistema anterior. No cuentan borradores, enviadas sin revisar, no enviadas ni rechazadas.
     *
     * @return list<self>
     */
    public static function consumption(): array
    {
        return [...self::approvedPendingManagement(), ...self::managed(), self::Closed];
    }

    /** @return list<self> Aprobadas que todavía no inician la gestión. */
    public static function approvedPendingManagement(): array
    {
        return [self::Approved, self::Adjusted];
    }
}

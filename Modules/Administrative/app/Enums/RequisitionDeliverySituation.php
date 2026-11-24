<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Situación de un empleado frente a su requisición de un período y una categoría, para el reporte "Entregas de
 * requisiciones por período" (decisiones del 2026-11-23). Responde a quién ya se le envió y quién no ha confirmado
 * el recibido; solo cubre requisiciones realizadas. Se calcula en RequisitionDeliveryReport; no se guarda.
 */
enum RequisitionDeliverySituation: string
{
    use HasLabelOptions;

    // La requisición quedó en Borrador o No enviada.
    case NotSubmitted = 'not_submitted';
    // Enviada; el director no la ha revisado.
    case InReview = 'in_review';
    case Rejected = 'rejected';
    // Aprobada (o con ajustes) y la gestión del período aún no inicia.
    case ToManage = 'to_manage';
    // En gestión y sin entregas todavía.
    case InManagement = 'in_management';
    // Se entregó una parte, todo confirmado; falta lo que se compra o lo que queda en inventario.
    case PartiallyDelivered = 'partially_delivered';
    // Hay al menos una entrega sin recibido confirmado (bloquea su próxima requisición).
    case Unconfirmed = 'unconfirmed';
    case Received = 'received';
    case ReceivedWithIssue = 'received_with_issue';

    public function label(): string
    {
        return match ($this) {
            self::NotSubmitted => 'Sin enviar',
            self::InReview => 'En revisión',
            self::Rejected => 'Rechazada',
            self::ToManage => 'Por gestionar',
            self::InManagement => 'En gestión',
            self::PartiallyDelivered => 'Entregada parcial',
            self::Unconfirmed => 'Enviada sin confirmar',
            self::Received => 'Recibida',
            self::ReceivedWithIssue => 'Recibida con novedad',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::NotSubmitted => 'bg-secondary',
            self::InReview => 'bg-info text-dark',
            self::Rejected => 'bg-danger',
            self::ToManage => 'bg-primary',
            self::InManagement => 'bg-dark',
            self::PartiallyDelivered => 'bg-light text-dark border',
            self::Unconfirmed => 'bg-warning text-dark',
            self::Received => 'bg-success',
            self::ReceivedWithIssue => 'bg-danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NotSubmitted => 'bi-pencil',
            self::InReview => 'bi-hourglass-split',
            self::Rejected => 'bi-x-circle',
            self::ToManage => 'bi-check2-square',
            self::InManagement => 'bi-gear',
            self::PartiallyDelivered => 'bi-box-seam',
            self::Unconfirmed => 'bi-truck',
            self::Received => 'bi-check-circle',
            self::ReceivedWithIssue => 'bi-exclamation-triangle',
        };
    }

    /** Situación según el estado de la requisición y si tiene entregas sin confirmar. */
    public static function for(RequisitionStatus $status, bool $hasUnconfirmed): self
    {
        if ($hasUnconfirmed) {
            return self::Unconfirmed;
        }

        return match ($status) {
            RequisitionStatus::Draft, RequisitionStatus::NotSubmitted => self::NotSubmitted,
            RequisitionStatus::Submitted => self::InReview,
            RequisitionStatus::Rejected => self::Rejected,
            RequisitionStatus::Approved, RequisitionStatus::Adjusted => self::ToManage,
            RequisitionStatus::InManagement => self::InManagement,
            RequisitionStatus::PartiallyDelivered, RequisitionStatus::Delivered => self::PartiallyDelivered,
            RequisitionStatus::Received => self::Received,
            RequisitionStatus::ReceivedWithIssue => self::ReceivedWithIssue,
        };
    }
}

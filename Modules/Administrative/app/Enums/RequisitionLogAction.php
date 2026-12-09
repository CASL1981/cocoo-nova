<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

/**
 * Acciones registradas en el historial de una requisición (RequisitionLog::$action), en el orden aproximado del flujo:
 * creación → envío → revisión del director → gestión → entrega → recibido.
 */
enum RequisitionLogAction: string
{
    // El empleado creó su requisición ordinaria.
    case Created = 'created';
    // Administrativa habilitó una requisición extraordinaria para el empleado (con justificación).
    case ExtraordinaryEnabled = 'extraordinary_enabled';
    // El empleado la envió a revisión.
    case Submitted = 'submitted';
    // Devuelta a Borrador (después del corte exige comentario y marca reopened_at).
    case Reverted = 'reverted';
    // Pasó el corte con la requisición en Borrador: quedó "No enviada" (se registra al abrir las pantallas, sin cron).
    case MarkedNotSubmitted = 'marked_not_submitted';
    // El director la aprobó sin cambios.
    case Approved = 'approved';
    // El director la aprobó cambiando alguna cantidad (approved_quantity).
    case Adjusted = 'adjusted';
    // El director la rechazó (motivo obligatorio, definitivo).
    case Rejected = 'rejected';
    // Se amplió el plazo de revisión (ReviewExtension).
    case ExtensionGranted = 'extension_granted';
    // Aprobada por Administrativa porque venció el plazo de revisión del director.
    case ApprovedOnExpiry = 'approved_on_expiry';
    // Inició la gestión del período y la categoría: cantidades congeladas en inventario / compra.
    case ManagementStarted = 'management_started';
    // Se registró una entrega al empleado.
    case Delivered = 'delivered';
    // El empleado (o Administrativa por él) confirmó el recibido sin novedad.
    case Received = 'received';
    // Recibido confirmado con novedad.
    case ReceivedWithIssue = 'received_with_issue';
    // Se compró por caja menor lo que faltaba de la requisición.
    case PettyCashPurchase = 'petty_cash_purchase';
    // Requisición inicial cargada del sistema anterior (ImportRequisitionHistory).
    case Imported = 'imported';

    /** Texto en español de la acción para el historial de la requisición. */
    public function label(): string
    {
        return match ($this) {
            self::Created => 'Creada',
            self::ExtraordinaryEnabled => 'Extraordinaria habilitada',
            self::Submitted => 'Enviada',
            self::Reverted => 'Devuelta a borrador',
            self::MarkedNotSubmitted => 'Quedó sin enviar al pasar el corte',
            self::Approved => 'Aprobada',
            self::Adjusted => 'Aprobada con ajustes',
            self::Rejected => 'Rechazada',
            self::ExtensionGranted => 'Prórroga de la revisión',
            self::ApprovedOnExpiry => 'Aprobada por vencimiento del plazo',
            self::ManagementStarted => 'Gestión iniciada',
            self::Delivered => 'Entrega registrada',
            self::Received => 'Recibido confirmado',
            self::ReceivedWithIssue => 'Recibido con novedad',
            self::PettyCashPurchase => 'Compra por caja menor',
            self::Imported => 'Cargada del sistema anterior',
        };
    }
}

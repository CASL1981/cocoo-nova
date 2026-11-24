<?php

declare(strict_types=1);

namespace Modules\Administrative\App\Enums;

/**
 * Acciones registradas en el historial de una requisición.
 */
enum RequisitionLogAction: string
{
    case Created = 'created';
    case ExtraordinaryEnabled = 'extraordinary_enabled';
    case Submitted = 'submitted';
    case Reverted = 'reverted';
    case MarkedNotSubmitted = 'marked_not_submitted';
    case Approved = 'approved';
    case Adjusted = 'adjusted';
    case Rejected = 'rejected';
    case ExtensionGranted = 'extension_granted';
    case ApprovedOnExpiry = 'approved_on_expiry';
    case ManagementStarted = 'management_started';
    case Delivered = 'delivered';
    case Received = 'received';
    case ReceivedWithIssue = 'received_with_issue';
    case PettyCashPurchase = 'petty_cash_purchase';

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
        };
    }
}

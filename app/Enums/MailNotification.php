<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Catálogo de los avisos que se envían por correo a los usuarios (decisiones del 2026-12-09). Fuente única de la
 * pestaña Mi cuenta → Notificaciones: cada aviso nuevo con correo se agrega aquí y se pasa a SystemNotice; nace
 * activo para todos. Los avisos de Usuarios y acceso (contraseña temporal, restablecer contraseña) y el envío de la
 * orden de compra al proveedor no hacen parte: siempre se envían.
 *
 * Obligatorio = quien lo recibe debe actuar y, si no lo hace, bloquea a otra persona o al proceso: no se puede apagar.
 * El orden de los casos es el orden en la pantalla.
 */
enum MailNotification: string
{
    case RequisitionReviewResult = 'requisition_review_result';
    case RequisitionDelivered = 'requisition_delivered';
    case RequisitionExtraordinarySubmitted = 'requisition_extraordinary_submitted';
    case RequisitionReviewExpired = 'requisition_review_expired';
    case RequisitionWithoutApprover = 'requisition_without_approver';
    case RequisitionReceiptIssue = 'requisition_receipt_issue';
    case RequisitionsReviewExpiredSummary = 'requisitions_review_expired_summary';
    case ProviderFormSigned = 'provider_form_signed';
    case CustomerFormPending = 'customer_form_pending';
    case CustomerFormResult = 'customer_form_result';
    case CustomerFormSigned = 'customer_form_signed';

    /** Nombre corto del aviso en la pestaña Notificaciones. */
    public function label(): string
    {
        return match ($this) {
            self::RequisitionReviewResult => 'Resultado de la revisión de tu requisición',
            self::RequisitionDelivered => 'Entrega de tu requisición',
            self::RequisitionExtraordinarySubmitted => 'Requisición extraordinaria por revisar',
            self::RequisitionReviewExpired => 'Venció el plazo de revisión',
            self::RequisitionWithoutApprover => 'Requisición sin aprobador',
            self::RequisitionReceiptIssue => 'Recibido con novedad',
            self::RequisitionsReviewExpiredSummary => 'Requisiciones con la revisión vencida',
            self::ProviderFormSigned => 'FO-300-01 diligenciado por el proveedor',
            self::CustomerFormPending => 'Formato de cliente por revisar',
            self::CustomerFormResult => 'Resultado del formato de cliente que enviaste',
            self::CustomerFormSigned => 'Formato diligenciado por el cliente',
        };
    }

    /** Texto de ayuda bajo el interruptor: qué dispara el aviso. */
    public function description(): string
    {
        return match ($this) {
            self::RequisitionReviewResult => 'Te avisa si tu requisición fue aprobada, aprobada con ajustes o rechazada.',
            self::RequisitionDelivered => 'Te avisa que Administrativa despachó tu requisición para que confirmes el recibido.',
            self::RequisitionExtraordinarySubmitted => 'Te avisa cuando un empleado de tu proceso envía una requisición extraordinaria.',
            self::RequisitionReviewExpired => 'Te avisa qué requisiciones ya no puedes revisar porque venció el plazo.',
            self::RequisitionWithoutApprover => 'Te avisa cuando se envía una requisición de un proceso sin director que la revise.',
            self::RequisitionReceiptIssue => 'Te avisa cuando un empleado confirma el recibido de una entrega con novedad.',
            self::RequisitionsReviewExpiredSummary => 'Te avisa qué requisiciones quedaron sin revisar al vencer el plazo.',
            self::ProviderFormSigned => 'Te avisa cuando un proveedor al que le enviaste el enlace diligencia y firma la actualización del FO-300-01.',
            self::CustomerFormPending => 'Te avisa cuando un formato de cliente (FO-300-14 / FO-300-36) llega a la etapa que te corresponde: verificación, cumplimiento o aprobación.',
            self::CustomerFormResult => 'Te avisa cuando el formato de cliente que enviaste a verificación queda aprobado o rechazado.',
            self::CustomerFormSigned => 'Te avisa cuando un cliente al que le enviaste el enlace diligencia y firma su formato de vinculación.',
        };
    }

    /**
     * Perfil que recibe el aviso: agrupa los interruptores en la pantalla y decide quién los ve
     * (un usuario sin ese perfil no ve el aviso en Mi cuenta → Notificaciones).
     */
    public function audience(): MailAudience
    {
        return match ($this) {
            self::RequisitionReviewResult, self::RequisitionDelivered => MailAudience::RequisitionRequester,
            self::RequisitionExtraordinarySubmitted, self::RequisitionReviewExpired => MailAudience::RequisitionReviewer,
            self::RequisitionWithoutApprover, self::RequisitionReceiptIssue, self::RequisitionsReviewExpiredSummary => MailAudience::RequisitionManager,
            self::ProviderFormSigned => MailAudience::ProviderManager,
            self::CustomerFormPending, self::CustomerFormResult, self::CustomerFormSigned => MailAudience::CustomerManager,
        };
    }

    /**
     * Motivo por el que no se puede apagar; null = el usuario lo puede apagar.
     * Hoy son obligatorios cuatro: la entrega (bloquea nuevas requisiciones del empleado), la requisición sin
     * aprobador, el resumen de revisiones vencidas (ambos detienen el proceso hasta que Administrativa actúe) y
     * la revisión vencida al director (2026-12-10: igual que su equivalente para Administrativa).
     */
    public function mandatoryReason(): ?string
    {
        return match ($this) {
            self::RequisitionDelivered => 'Mientras no confirmes el recibido no puedes hacer otra requisición.',
            self::RequisitionReviewExpired => 'Venció tu plazo de revisión: la requisición queda detenida hasta que Administrativa dé una prórroga o la apruebe.',
            self::RequisitionWithoutApprover => 'Nadie puede revisar esa requisición hasta que se asigne el director del proceso.',
            self::RequisitionsReviewExpiredSummary => 'Las requisiciones quedan detenidas hasta que des una prórroga o las apruebes.',
            default => null,
        };
    }

    /** Obligatorio: MailPreferences::set() no deja apagarlo y wants() lo envía aunque figure en mail_opt_outs. */
    public function isMandatory(): bool
    {
        return $this->mandatoryReason() !== null;
    }
}

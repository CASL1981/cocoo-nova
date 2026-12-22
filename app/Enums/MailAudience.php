<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Perfil al que va dirigido un aviso por correo (decisión del 2026-12-09, opción A): en Mi cuenta → Notificaciones
 * cada usuario ve solo los avisos de los perfiles que tiene hoy. Cada perfil se resuelve con una habilidad del Gate
 * que aplica las mismas reglas que deciden a quién se envía el aviso (las define el módulo dueño del proceso).
 */
enum MailAudience: string
{
    case RequisitionRequester = 'requisition_requester';
    case RequisitionReviewer = 'requisition_reviewer';
    case RequisitionManager = 'requisition_manager';
    case ProviderManager = 'provider_manager';
    case CustomerManager = 'customer_manager';

    /** Título del grupo en la pantalla. */
    public function label(): string
    {
        return match ($this) {
            self::RequisitionRequester => 'Requisiciones · como solicitante',
            self::RequisitionReviewer => 'Requisiciones · como revisor',
            self::RequisitionManager => 'Requisiciones · Administrativa',
            self::ProviderManager => 'Proveedores',
            self::CustomerManager => 'Clientes',
        };
    }

    /** Ícono Bootstrap Icons del encabezado del grupo. */
    public function icon(): string
    {
        return match ($this) {
            self::RequisitionRequester => 'bi-cart',
            self::RequisitionReviewer => 'bi-inbox',
            self::RequisitionManager => 'bi-briefcase',
            self::ProviderManager => 'bi-person-vcard',
            self::CustomerManager => 'bi-person-lines-fill',
        };
    }

    /**
     * Habilidad del Gate que indica si el usuario tiene el perfil:
     * - solicitante: puede hacer requisiciones (users.can_request_supplies y activo);
     * - revisor: director o reemplazo vigente que cubre requisiciones de algún proceso;
     * - Administrativa: quien recibe los avisos de gestión (RequisitionReviewRules::isManager);
     * - Proveedores: quien puede editar proveedores de algún proceso (administrativos o comerciales).
     * - Clientes: quien registra o procesa clientes, el oficial de cumplimiento y quien aprueba por Comercial o Gerencia.
     *
     * MailPreferences::visibleTo() evalúa esta habilidad con Gate::forUser(): si el usuario pierde el perfil,
     * deja de ver el grupo; sus apagados guardados se conservan y vuelven a aplicar si recupera el perfil.
     */
    public function ability(): string
    {
        return match ($this) {
            self::RequisitionRequester => 'request-supplies',
            self::RequisitionReviewer => 'review-requisitions',
            self::RequisitionManager => 'receive-requisition-manager-notices',
            self::ProviderManager => 'manage-providers',
            self::CustomerManager => 'manage-customers',
        };
    }
}

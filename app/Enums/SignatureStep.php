<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Paso de un documento que se firma electrónicamente (con reautenticación por contraseña): FO-300-01 y orden de compra.
 */
enum SignatureStep: string
{
    use HasLabelOptions;

    case Submit = 'submit';
    case Verify = 'verify';
    case Compliance = 'compliance';
    case ApprovalAdministrative = 'approval_administrative';
    case ApprovalCommercial = 'approval_commercial';
    case Management = 'management';
    // Orden de compra FO-400-28 (solo con la firma electrónica de órdenes activa, AdministrativeSettings).
    case PurchaseOrderReview = 'purchase_order_review';
    case PurchaseOrderApproval = 'purchase_order_approval';

    public function label(): string
    {
        return match ($this) {
            self::Submit => 'Envío a verificación',
            self::Verify => 'Verificación de la información',
            self::Compliance => 'Revisión del oficial de cumplimiento',
            self::ApprovalAdministrative => 'Aprobación de la vinculación administrativa',
            self::ApprovalCommercial => 'Aprobación de la vinculación comercial',
            self::Management => 'Aprobación de Gerencia',
            self::PurchaseOrderReview => 'Revisión de la orden de compra',
            self::PurchaseOrderApproval => 'Aprobación de la orden de compra',
        };
    }

    /** Paso de aprobación del director del proceso de la vinculación. */
    public static function approvalFor(ProviderScope $scope): self
    {
        return match ($scope) {
            ProviderScope::Administrative => self::ApprovalAdministrative,
            ProviderScope::Commercial => self::ApprovalCommercial,
        };
    }
}

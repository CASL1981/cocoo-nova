<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Paso de un documento que se firma electrónicamente (con reautenticación por contraseña): FO-300-01, orden de compra y
 * formato de clientes FO-300-14 / FO-300-36 (este último reutiliza Submit, Verify y Compliance y agrega CustomerApproval).
 *
 * Se guarda en electronic_signatures.step (RecordElectronicSignature). Al devolver el documento a
 * Borrador o corregir un rechazo, las firmas de los pasos internos se anulan (voidAll); la del proveedor y la del
 * cliente (firmas del tercero desde su enlace, thirdParty()) se conservan.
 */
enum SignatureStep: string
{
    use HasLabelOptions;

    // FO-300-01: el proveedor firma desde el enlace de actualización (sin usuario, con código por correo; 2026-12-11).
    // Firmante: representante legal (jurídica) o la persona (natural).
    case ProviderSignature = 'provider';
    // FO-300-01: quien diligencia envía a verificación.
    case Submit = 'submit';
    // FO-300-01: el verificador confirma la información.
    case Verify = 'verify';
    // FO-300-01: visto bueno del oficial de cumplimiento (proveedores PEP).
    case Compliance = 'compliance';
    // FO-300-01: un paso de aprobación por cada vinculación (ver approvalFor()).
    case ApprovalAdministrative = 'approval_administrative';
    case ApprovalCommercial = 'approval_commercial';
    // FO-300-01: "Aprobar como Gerencia" (solo PEP con ManagementApprovalMode::System).
    case Management = 'management';
    // Orden de compra FO-400-28 (solo con la firma electrónica de órdenes activa, AdministrativeSettings).
    case PurchaseOrderReview = 'purchase_order_review';
    case PurchaseOrderApproval = 'purchase_order_approval';
    // Formato de clientes: la única firma de aprobación (Dirección Comercial, o Gerencia para PEP y asociados).
    case CustomerApproval = 'customer_approval';
    // Formato de clientes: el cliente firma desde su enlace (sin usuario, con código por correo; fase 3, 2026-12-22).
    // Firmante: representante legal (jurídica) o la persona (natural).
    case CustomerSignature = 'customer';

    /** Texto del paso en el sello del PDF y en la consulta por código de verificación. */
    public function label(): string
    {
        return match ($this) {
            self::ProviderSignature => 'Firma del proveedor',
            self::Submit => 'Envío a verificación',
            self::Verify => 'Verificación de la información',
            self::Compliance => 'Revisión del oficial de cumplimiento',
            self::ApprovalAdministrative => 'Aprobación de la vinculación administrativa',
            self::ApprovalCommercial => 'Aprobación de la vinculación comercial',
            self::Management => 'Aprobación de Gerencia',
            self::PurchaseOrderReview => 'Revisión de la orden de compra',
            self::PurchaseOrderApproval => 'Aprobación de la orden de compra',
            self::CustomerApproval => 'Aprobación de la vinculación del cliente',
            self::CustomerSignature => 'Firma del cliente',
        };
    }

    /**
     * Firma del tercero desde su enlace (proveedor o cliente): voidAll no la anula, solo la reemplaza otra suya.
     *
     * @return list<self>
     */
    public static function thirdParty(): array
    {
        return [self::ProviderSignature, self::CustomerSignature];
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

<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Cargos fijos de la sección "Contactos" del formato FO-300-01.
 *
 * Cada versión tiene a lo sumo un contacto por rol (cinco filas fijas), con nombre, cargo
 * (job_title, "No informado" en lo histórico), teléfono y correo.
 */
enum ProviderContactRole: string
{
    use HasLabelOptions;

    // Segunda opción para enviar la orden de compra si no hay representante de ventas.
    case SalesManager = 'sales_manager';
    // Primer destinatario del correo de la orden de compra (PurchaseOrderWorkflow).
    case SalesRepresentative = 'sales_representative';
    case Billing = 'billing';
    // Cartera: cobros y estado de cuenta.
    case Collections = 'collections';
    // Dirección técnica del proveedor (responsable sanitario de medicamentos y dispositivos).
    case TechnicalDirector = 'technical_director';

    /** Texto del rol tal como aparece en el formato. */
    public function label(): string
    {
        return match ($this) {
            self::SalesManager => 'Jefe comercial o jefe de ventas',
            self::SalesRepresentative => 'Representante de ventas',
            self::Billing => 'Facturación',
            self::Collections => 'Cartera',
            self::TechnicalDirector => 'Dirección técnica',
        };
    }
}

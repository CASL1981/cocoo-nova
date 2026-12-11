<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;

/**
 * Cómo aprueba la Gerencia a los proveedores PEP (Datos de la empresa).
 *
 * En físico, la firma de Gerencia se registra en el sistema como información y no bloquea la
 * aprobación del director del proceso. En el sistema, la versión no queda aprobada sin ella.
 */
enum ManagementApprovalMode: string
{
    use HasLabelOptions;

    // Valor por defecto de CompanySettings::provider_pep_management_approval: Gerencia firma el
    // formato en papel y quien tiene el permiso process lo registra (registerPhysicalManagementApproval).
    case Physical = 'physical';
    // El director de Gerencia (o su reemplazo) usa "Aprobar como Gerencia" (approveAsManagement)
    // y la versión PEP no queda aprobada sin esa firma (ProviderVersion::isFullyApproved).
    case System = 'system';

    /** Texto de la opción en Datos de la empresa. */
    public function label(): string
    {
        return match ($this) {
            self::Physical => 'En físico (se registra en el sistema)',
            self::System => 'En el sistema',
        };
    }
}
